<?php

namespace Tests\Feature;

use App\Services\FileStorageService;
use App\Services\IdMaskingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\Geolistrik\LaporanGeolistrik;
use Modules\Laporan\Models\Geolistrik\SurveiGeolistrik;
use Modules\Laporan\Models\Geolistrik\TitikMataAir;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use Modules\Laporan\Models\Kekeringan\SurveiLapangan;
use Tests\Support\WilayahFixtures;
use Tests\TestCase;

class AmbilFotoApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private string $desaId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION public.uuid_max(uuid, uuid)
                RETURNS uuid AS $$
                BEGIN
                    RETURN CASE
                        WHEN $1 IS NULL THEN $2
                        WHEN $2 IS NULL THEN $1
                        WHEN $1 > $2 THEN $1
                        ELSE $2
                    END;
                END;
                $$ LANGUAGE plpgsql IMMUTABLE;

                DO $$
                BEGIN
                    IF NOT EXISTS (
                        SELECT 1 FROM pg_aggregate
                        JOIN pg_proc ON pg_proc.oid = pg_aggregate.aggfnoid
                        WHERE proname = 'max' AND proargtypes = '2950'::oidvector
                    ) THEN
                        CREATE AGGREGATE max(uuid) (
                            SFUNC = public.uuid_max,
                            STYPE = uuid
                        );
                    END IF;
                END $$;
            SQL);
        }

        WilayahFixtures::buat();
        $this->desaId = WilayahFixtures::DESA_ID;

        $this->admin = User::create([
            'id'           => 'ADM-FOTO-001',
            'nama_panjang' => 'Admin Uji Foto',
            'email'        => 'admin.foto@example.com',
            'password'     => 'Password123',
            'nik'          => '3509010000000099',
            'alamat'       => 'Kantor BPBD Jember',
            'no_hp'        => '081234567899',
            'id_role'      => User::ROLE_ADMIN,
            'id_desa'      => $this->desaId,
            'is_active'    => true,
        ]);
    }

    /**
     * Test 1: Simpan laporan dengan foto, lalu ambil detail via API laporan-kekeringan/{id}.
     */
    public function test_api_mengembalikan_foto_pada_detail_laporan_kekeringan(): void
    {
        $fileStorage = app(FileStorageService::class);
        $fakeImage = UploadedFile::fake()->image('kondisi_lapangan.jpg', 800, 600);
        $storedPath = $fileStorage->storeImage($fakeImage, FileStorageService::DIR_LAPORAN_KEKERINGAN);

        $laporan = LaporanKekeringan::create([
            'id_user'           => $this->admin->id,
            'id_desa'           => $this->desaId,
            'nama_pelapor'      => 'Pelapor Uji Foto',
            'kontak_pelapor'    => '081234567890',
            'deskripsi'         => 'Uji coba ambil foto via API',
            'alamat_lokasi'     => 'Jl. Jawa No. 10',
            'tanggal_pelaporan' => now(),
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
            'foto'              => [$storedPath],
        ]);

        $thumbPath = $fileStorage->thumbnailPath($storedPath);

        $response = $this->actingAs($this->admin)
            ->getJson("/api/v1/laporan-kekeringan/{$laporan->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', IdMaskingService::mask($laporan->id))
            ->assertJsonPath('data.foto.0', $storedPath)
            ->assertJsonPath('data.fotos.0.url_foto', $fileStorage->url($storedPath))
            ->assertJsonPath('data.fotos.0.url_thumbnail', $fileStorage->url($thumbPath));

        // Pastikan file fisik & thumbnail ada di storage disk public
        Storage::disk('public')->assertExists($storedPath);
        Storage::disk('public')->assertExists($thumbPath);
    }

    /**
     * Test 2: Ambil foto scan titik mata air via katalog dan GeoJSON sebaran WebGIS.
     */
    public function test_api_mengembalikan_foto_scan_titik_mata_air_dan_peta_spasial(): void
    {
        $fileStorage = app(FileStorageService::class);
        $fakeScan = UploadedFile::fake()->image('hasil_scan.png', 800, 600);
        $scanPath = $fileStorage->storeImage($fakeScan, FileStorageService::DIR_TITIK_MATA_AIR);

        // Buat laporan geolistrik dan survei geolistrik sebagai relasi
        $laporanGeo = LaporanGeolistrik::create([
            'id_user'           => $this->admin->id,
            'id_desa'           => $this->desaId,
            'deskripsi'         => 'Pencarian sumber air bersih',
            'alamat_lokasi'     => 'Dusun Krajan',
            'foto'              => ['laporan/geolistrik/dummy-geo.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7100, -8.1600), 4326)"),
        ]);

        $surveiGeo = SurveiGeolistrik::create([
            'id_laporan_geolistrik' => $laporanGeo->id,
            'id_petugas'            => $this->admin->id,
            'tanggal_survei'        => now(),
            'catatan_hasil'         => 'Terdeteksi akuifer air tanah',
        ]);

        $titik = TitikMataAir::create([
            'id_survei_geolistrik' => $surveiGeo->id,
            'keterangan'           => 'Titik Potensial Mata Air 1',
            'foto_scan'            => $scanPath,
            'lokasi'               => DB::raw("ST_SetSRID(ST_MakePoint(113.7100, -8.1600), 4326)"),
        ]);

        $maskedTitikId = IdMaskingService::mask($titik->id);

        // Tes 1: Katalog Publik Titik Mata Air
        $resKatalog = $this->getJson('/api/v1/titik-mata-air');
        $resKatalog->assertOk();
        $this->assertNotEmpty($resKatalog->json('data.data'));
        $katalogItems = collect($resKatalog->json('data.data'));
        $item = $katalogItems->firstWhere('id', $maskedTitikId);
        $this->assertNotNull($item);
        $this->assertEquals($scanPath, $item['foto_scan']);
        $this->assertEquals($fileStorage->url($scanPath), $item['foto_scan_url']);
        $this->assertEquals($fileStorage->thumbnailUrl($scanPath), $item['foto_scan_thumbnail_url']);
        $this->assertStringContainsString('/thumbs/', $item['foto_scan_thumbnail_url']);

        // Tes 2: Feed WebGIS Sebaran Mata Air (GeoJSON)
        $resPeta = $this->getJson('/api/v1/peta/sebaran-mata-air');
        $resPeta->assertOk();
        $features = collect($resPeta->json('features'));
        $feature = $features->firstWhere('properties.id', $maskedTitikId);
        $this->assertNotNull($feature);
        $this->assertEquals($scanPath, $feature['properties']['foto_scan']);
        $this->assertEquals($fileStorage->thumbnailUrl($scanPath), $feature['properties']['foto_thumbnail']);
        $this->assertEquals('survei_geolistrik', $feature['properties']['jenis_laporan']);
    }

    /**
     * Test 3: Ambil dokumentasi hasil survei lapangan via API detail survei.
     */
    public function test_api_mengembalikan_dokumentasi_survei_lapangan(): void
    {
        $fileStorage = app(FileStorageService::class);
        $fakeDoc = UploadedFile::fake()->image('dokumentasi_survei.webp', 640, 480);
        $docPath = $fileStorage->storeImage($fakeDoc, FileStorageService::DIR_SURVEI_LAPANGAN);

        $laporan = LaporanKekeringan::create([
            'id_user'           => $this->admin->id,
            'id_desa'           => $this->desaId,
            'nama_pelapor'      => 'Pelapor Survei',
            'kontak_pelapor'    => '081234567899',
            'deskripsi'         => 'Laporan untuk survei',
            'alamat_lokasi'     => 'Jl. Kalimantan',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);

        $survei = new SurveiLapangan([
            'id_laporan'         => $laporan->id,
            'id_petugas'         => $this->admin->id,
            'tanggal_survei'     => now(),
            'kondisi_kekeringan' => 'Kritis',
            'hasil_survei'       => 'Debit sumur mengering',
            'rekomendasi'        => 'Droping air segera',
            'dokumentasi'        => $docPath,
        ]);
        $survei->lokasi = DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)");
        $survei->save();

        $response = $this->actingAs($this->admin)
            ->getJson("/api/v1/survei-lapangan/{$survei->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', IdMaskingService::mask($survei->id))
            ->assertJsonPath('data.dokumentasi', $docPath)
            ->assertJsonPath('data.dokumentasi_url', $fileStorage->url($docPath))
            ->assertJsonPath('data.dokumentasi_thumbnail_url', $fileStorage->thumbnailUrl($docPath));

        Storage::disk('public')->assertExists($docPath);
        Storage::disk('public')->assertExists($fileStorage->thumbnailPath($docPath));
    }
}
