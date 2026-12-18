<?php

namespace Tests\Feature;

use App\Services\FileStorageService;
use App\Services\IdMaskingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\DropingAir\LaporanDropingAir;
use Modules\Laporan\Models\Geolistrik\LaporanGeolistrik;
use Modules\Laporan\Models\Geolistrik\SurveiGeolistrik;
use Modules\Laporan\Models\Geolistrik\TitikMataAir;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use Modules\Laporan\Services\KekeringanService;
use Tests\TestCase;

class PetaSpasialTest extends TestCase
{
    use DatabaseTransactions;

    private string $desaId;
    private User $warga;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        \Illuminate\Support\Facades\Cache::flush();

        DB::table('kecamatan')->updateOrInsert(
            ['id' => '35.09.19'],
            [
                'nama_kecamatan' => 'Kaliwates',
                'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $this->desaId = '35.09.19.1004';
        DB::table('desa')->updateOrInsert(
            ['id' => $this->desaId],
            [
                'id_kecamatan' => '35.09.19',
                'nama_desa' => 'Kaliwates',
                'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $this->warga = User::updateOrCreate(
            ['id' => 'WRG-MAP-001'],
            [
                'nama_panjang' => 'Warga Peta',
                'email' => 'warga.map@example.com',
                'password' => 'Password123',
                'nik' => '3509010000000061',
                'alamat' => 'Dusun Krajan',
                'no_hp' => '081234567861',
                'id_role' => User::ROLE_WARGA,
                'id_desa' => $this->desaId,
                'is_active' => true,
            ]
        );
    }

    public function test_feed_laporan_daerah_peta_mengembalikan_feature_collection_lengkap(): void
    {
        // Hitung baseline sebelum insert untuk lingkungan database persisten
        $baselineKekeringan = LaporanKekeringan::count();
        $baselineDroping = LaporanDropingAir::count();
        $baselineMataAir = TitikMataAir::count() + LaporanGeolistrik::count();

        // 1. Data Kekeringan
        LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'deskripsi' => 'Sumur mengering',
            'alamat_lokasi' => 'RT 01',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7001, -8.1701), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        // 2. Data Droping Air
        LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => 'SP01',
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Butuh 5000 liter',
            'alamat_lokasi' => 'RT 02',
            'volume_air' => 5000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7002, -8.1702), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        // 3. Data Titik Mata Air
        $laporanGeo = LaporanGeolistrik::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id' => 'GEO260900099',
            'deskripsi' => 'Geolistrik Map',
            'alamat_lokasi' => 'RT 03',
            'foto' => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7003, -8.1703), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $survei = SurveiGeolistrik::create([
            'id_laporan_geolistrik' => $laporanGeo->id,
            'id_petugas' => $this->warga->id,
            'tanggal_survei' => '2026-09-29',
            'catatan_hasil' => 'Potensi air tinggi',
        ]);

        $titikMataAir = TitikMataAir::create([
            'id_survei_geolistrik' => $survei->id,
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7004, -8.1704), 4326)"),
            'foto_scan' => 'scan.webp',
            'keterangan' => 'Mata air alami',
        ]);

        // Request API rute baru: /api/v1/peta/laporan-daerah
        $response = $this->getJson('/api/v1/peta/laporan-daerah');

        $response->assertOk()
            ->assertHeader('Pragma', 'no-cache')
            ->assertHeader('Expires', '0')
            ->assertJsonPath('success', true);
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('must-revalidate', (string) $response->headers->get('Cache-Control'));

        $response->assertJsonPath('data.statistik.total_kekeringan', $baselineKekeringan + 1)
            ->assertJsonPath('data.statistik.total_droping_air', $baselineDroping + 1)
            ->assertJsonPath('data.statistik.total_titik_mata_air', $baselineMataAir + 2)
            ->assertJsonPath('data.layers.kekeringan.type', 'FeatureCollection')
            ->assertJsonPath('data.layers.droping_air.type', 'FeatureCollection')
            ->assertJsonPath('data.layers.titik_mata_air.type', 'FeatureCollection');

        // Verifikasi ID survei & laporan geolistrik pada layer mata air sudah ter-masking
        $mataAirFeature = collect($response->json('data.layers.titik_mata_air.features'))
            ->firstWhere('properties.id', IdMaskingService::mask($titikMataAir->id));
        $this->assertNotNull($mataAirFeature);
        $this->assertSame(IdMaskingService::mask($survei->id), $mataAirFeature['properties']['id_survei_geolistrik']);
        $this->assertSame(IdMaskingService::mask($laporanGeo->id), $mataAirFeature['properties']['id_laporan_geolistrik']);
        $this->assertNotSame($survei->id, $mataAirFeature['properties']['id_survei_geolistrik']);
        $this->assertNotSame($laporanGeo->id, $mataAirFeature['properties']['id_laporan_geolistrik']);

        // Request API rute alias kompatibilitas: /api/v1/peta/agregasi
        $aliasResponse = $this->getJson('/api/v1/peta/agregasi');
        $aliasResponse->assertOk()->assertJsonPath('success', true);
    }

    public function test_feed_layer_individual_mengembalikan_geojson_valid(): void
    {
        $responseKekeringan = $this->getJson('/api/v1/peta/sebaran-kekeringan');
        $responseKekeringan->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        $responseDroping = $this->getJson('/api/v1/peta/sebaran-droping-air');
        $responseDroping->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        $responseMataAir = $this->getJson('/api/v1/peta/sebaran-mata-air');
        $responseMataAir->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        $responseKec = $this->getJson('/api/v1/peta/poligon-kecamatan');
        $responseKec->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');
        $this->assertNotEmpty($responseKec->json('features'));

        $responseBatasKec = $this->getJson('/api/v1/peta/batas-kecamatan');
        $responseBatasKec->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');
        $this->assertNotEmpty($responseBatasKec->json('features'));

        $responseDesa = $this->getJson('/api/v1/peta/poligon-desa');
        $responseDesa->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');
        $this->assertNotEmpty($responseDesa->json('features'));
    }

    public function test_filter_sebaran_kekeringan_berdasarkan_kecamatan_dan_radius_sekitar(): void
    {
        $desa = DB::table('desa')->where('id', $this->desaId)->first();

        LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'deskripsi' => 'Sumur mengering',
            'alamat_lokasi' => 'RT 01',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7001, -8.1701), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        // 1. Filter kecamatan yang cocok
        $resKec = $this->getJson('/api/v1/peta/sebaran-kekeringan?id_kecamatan=' . $desa->id_kecamatan);
        $resKec->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        // 2. Filter radius sekitar koordinat titik (radius 5 km harus menjangkau titik 113.7001, -8.1701)
        $resRadius = $this->getJson('/api/v1/peta/sebaran-kekeringan?lat=-8.1701&lng=113.7001&radius_km=5');
        $resRadius->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');
        $this->assertGreaterThanOrEqual(1, count($resRadius->json('features')));

        // 3. Filter radius di koordinat yang sangat jauh (misal Surabaya -7.25, 112.75 radius 1 km tidak ada data)
        $resFar = $this->getJson('/api/v1/peta/sebaran-kekeringan?lat=-7.2500&lng=112.7500&radius_km=1');
        $resFar->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');
        $this->assertCount(0, $resFar->json('features'));
    }

    public function test_daftar_laporan_mendukung_filter_kecamatan_dan_radius_pengguna(): void
    {
        $desa = DB::table('desa')->where('id', $this->desaId)->first();

        // Buat laporan untuk warga penguji
        LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'deskripsi' => 'Uji Filter Laporan Sekitar',
            'alamat_lokasi' => 'Jl. Kaliwates',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7001, -8.1701), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        // 1. Filter kecamatan
        $res = $this->actingAs($this->warga, 'sanctum')
            ->getJson('/api/v1/laporan-kekeringan?id_kecamatan=' . $desa->id_kecamatan);
        $res->assertOk()
            ->assertJsonPath('success', true);
        $this->assertGreaterThanOrEqual(1, count($res->json('data.data')));

        // 2. Filter radius sekitar koordinat
        $resRadius = $this->actingAs($this->warga, 'sanctum')
            ->getJson('/api/v1/laporan-kekeringan?latitude=-8.1701&longitude=113.7001&radius_km=5');
        $resRadius->assertOk()
            ->assertJsonPath('success', true);
        $this->assertGreaterThanOrEqual(1, count($resRadius->json('data.data')));
    }

    public function test_sebaran_embung_mengembalikan_feature_collection(): void
    {
        DB::table('embung_jember')->insert([
            'nama_embung'           => 'Embung Uji Coba',
            'desa_kelurahan'        => 'Kaliwates',
            'kecamatan'             => 'Kaliwates',
            'latitude'              => -8.1700,
            'longitude'             => 113.7000,
            'luas_m2'               => 5000.00,
            'fungsi_utama'          => 'Irigasi Pertanian',
            'kondisi_infrastruktur' => 'Baik',
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);

        $res = $this->getJson('/api/v1/peta/sebaran-embung');
        $res->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        $this->assertGreaterThanOrEqual(1, count($res->json('features')));
        $first = $res->json('features.0');
        $this->assertEquals('Feature', $first['type']);
        $this->assertEquals('Point', $first['geometry']['type']);
        $this->assertArrayHasKey('nama_embung', $first['properties']);
        $this->assertArrayHasKey('fungsi_utama', $first['properties']);
    }

    public function test_permohonan_geolistrik_warga_masuk_ke_layer_peta(): void
    {
        $laporanGeo = LaporanGeolistrik::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id' => 'GEO261000001',
            'deskripsi' => 'Permohonan survei geolistrik pesantren',
            'alamat_lokasi' => 'Jl. Kalimantan No. 37',
            'foto' => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7170, -8.1630), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $res = $this->getJson('/api/v1/peta/sebaran-mata-air');
        $res->assertOk();

        $features = collect($res->json('features'));
        $geoFeature = $features->firstWhere('properties.id', IdMaskingService::mask('GEO261000001'));

        $this->assertNotNull($geoFeature, 'Permohonan warga GEO261000001 harus ada di layer peta geolistrik');
        $this->assertEquals('geolistrik', $geoFeature['properties']['jenis_laporan']);
        $this->assertEquals('permohonan_warga', $geoFeature['properties']['kategori_geolistrik']);
        $this->assertEquals('Masyarakat', $geoFeature['properties']['sumber_pelapor']);
        $this->assertEquals('Permohonan survei geolistrik pesantren', $geoFeature['properties']['deskripsi']);
        $this->assertEquals(113.717, round($geoFeature['geometry']['coordinates'][0], 4));
        $this->assertEquals(-8.163, round($geoFeature['geometry']['coordinates'][1], 4));
    }

    public function test_cache_laporan_daerah_terinvalidation_secara_instan_saat_admin_memberikan_feedback(): void
    {
        $admin = User::updateOrCreate(
            ['id' => 'ADM-MAP-001'],
            [
                'nama_panjang' => 'Admin Peta',
                'email'        => 'admin.map@example.com',
                'password'     => 'Password123',
                'nik'          => '3509010000000099',
                'alamat'       => 'Kantor BPBD',
                'no_hp'        => '081234567899',
                'id_role'      => User::ROLE_ADMIN,
                'id_desa'      => $this->desaId,
                'is_active'    => true,
            ]
        );

        $laporan = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'deskripsi'         => 'Sumur mengering uji invalidasi cache',
            'alamat_lokasi'     => 'RT 05',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7005, -8.1705), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $maskedLaporanId = IdMaskingService::mask($laporan->id);

        // 1. Guest memanggil endpoint peta pertama kali -> tersimpan di cache
        $firstResponse = $this->getJson('/api/v1/peta/laporan-daerah');
        $firstResponse->assertOk();

        $featuresFirst = collect($firstResponse->json('data.layers.kekeringan.features'));
        $targetFirst = $featuresFirst->firstWhere('properties.id', $maskedLaporanId);
        $this->assertNotNull($targetFirst);
        $this->assertEquals('menunggu', $targetFirst['properties']['status_laporan']);

        // 2. Admin memberikan feedback screening awal 'diterima'
        app(KekeringanService::class)->berikanFeedback(
            $laporan,
            [
                'tahap_feedback' => 'screening_awal',
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Laporan lolos screening awal, siap disurvei.',
            ],
            $admin
        );

        // 3. Guest memanggil endpoint peta kedua kali -> harus langsung up-to-date (status diterima_awal)
        $secondResponse = $this->getJson('/api/v1/peta/laporan-daerah');
        $secondResponse->assertOk();
        $this->assertStringContainsString('no-cache', (string) $secondResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $secondResponse->headers->get('Cache-Control'));

        $featuresSecond = collect($secondResponse->json('data.layers.kekeringan.features'));
        $targetSecond = $featuresSecond->firstWhere('properties.id', $maskedLaporanId);
        $this->assertNotNull($targetSecond);
        $this->assertEquals('diterima_awal', $targetSecond['properties']['status_laporan']);
        $this->assertEquals('diterima_awal', $targetSecond['properties']['status']);
    }

    public function test_feed_laporan_daerah_mengembalikan_url_foto_untuk_kekeringan_dan_droping_air(): void
    {
        $fileStorage = app(FileStorageService::class);
        $pathKekeringan = 'laporan/kekeringan/Kekeringan-2026-10-dummy00001.webp';
        $pathDroping = 'laporan/droping-air/Dropingair-2026-10-dummy00001.webp';

        $laporanDenganFoto = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'deskripsi' => 'Sawah mengering uji foto peta',
            'alamat_lokasi' => 'Dusun Krajan',
            'foto' => [$pathKekeringan],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7011, -8.1711), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $droping = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => 'SP01',
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Droping air tandon uji foto peta',
            'alamat_lokasi' => 'RT 03',
            'volume_air' => 5000,
            'foto' => [$pathDroping],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7013, -8.1713), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $response = $this->getJson('/api/v1/peta/laporan-daerah');
        $response->assertOk();

        $kekeringanFeatures = collect($response->json('data.layers.kekeringan.features'));
        $dropingFeatures = collect($response->json('data.layers.droping_air.features'));

        $featDenganFoto = $kekeringanFeatures->firstWhere('properties.id', IdMaskingService::mask($laporanDenganFoto->id));
        $featDroping = $dropingFeatures->firstWhere('properties.id', IdMaskingService::mask($droping->id));

        $this->assertNotNull($featDenganFoto);
        $this->assertSame($fileStorage->url($pathKekeringan), $featDenganFoto['properties']['foto']);
        $this->assertSame($fileStorage->thumbnailUrl($pathKekeringan), $featDenganFoto['properties']['foto_thumbnail']);

        $this->assertNotNull($featDroping);
        $this->assertSame($fileStorage->url($pathDroping), $featDroping['properties']['foto']);
        $this->assertSame($fileStorage->thumbnailUrl($pathDroping), $featDroping['properties']['foto_thumbnail']);
    }

    public function test_peta_mengembalikan_created_at_iso_lengkap_dan_mendukung_filter_tahun_wib(): void
    {
        $wib2025Akhir = Carbon::create(2025, 12, 31, 23, 30, 0, 'Asia/Jakarta')->utc();
        $wib2026Awal = Carbon::create(2026, 1, 1, 0, 30, 0, 'Asia/Jakarta')->utc();
        $wib2026Sore = Carbon::create(2026, 1, 1, 15, 45, 20, 'Asia/Jakarta')->utc();

        $kkr2025 = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'deskripsi'         => 'Kekeringan akhir tahun 2025 WIB',
            'alamat_lokasi'     => 'RT 01',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7021, -8.1721), 4326)"),
            'tanggal_pelaporan' => '2025-12-31',
        ]);
        $kkr2025->forceFill(['created_at' => $wib2025Akhir])->save();

        $kkr2026Pagi = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'deskripsi'         => 'Kekeringan awal tahun 2026 WIB (00:30 WIB)',
            'alamat_lokasi'     => 'RT 02',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7022, -8.1722), 4326)"),
            'tanggal_pelaporan' => '2026-01-01',
        ]);
        $kkr2026Pagi->forceFill(['created_at' => $wib2026Awal])->save();

        $kkr2026Sore = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'deskripsi'         => 'Kekeringan awal tahun 2026 WIB (15:45 WIB)',
            'alamat_lokasi'     => 'RT 03',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7023, -8.1723), 4326)"),
            'tanggal_pelaporan' => '2026-01-01',
        ]);
        $kkr2026Sore->forceFill(['created_at' => $wib2026Sore])->save();

        $drp2025 = LaporanDropingAir::create([
            'id_user'             => $this->warga->id,
            'id_desa'             => $this->desaId,
            'id_status_pengaduan' => 'SP01',
            'id_tujuan_droping'   => 'TDA01',
            'deskripsi'           => 'Droping air 2025',
            'alamat_lokasi'       => 'RT 04',
            'volume_air'          => 4000,
            'foto'                => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi'              => DB::raw("ST_SetSRID(ST_MakePoint(113.7024, -8.1724), 4326)"),
            'tanggal_pelaporan'   => '2025-07-10',
        ]);
        $drp2025->forceFill(['created_at' => Carbon::create(2025, 7, 10, 10, 15, 0, 'Asia/Jakarta')->utc()])->save();

        $drp2026 = LaporanDropingAir::create([
            'id_user'             => $this->warga->id,
            'id_desa'             => $this->desaId,
            'id_status_pengaduan' => 'SP01',
            'id_tujuan_droping'   => 'TDA01',
            'deskripsi'           => 'Droping air 2026',
            'alamat_lokasi'       => 'RT 05',
            'volume_air'          => 5000,
            'foto'                => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi'              => DB::raw("ST_SetSRID(ST_MakePoint(113.7025, -8.1725), 4326)"),
            'tanggal_pelaporan'   => '2026-06-12',
        ]);
        $drp2026->forceFill(['created_at' => Carbon::create(2026, 6, 12, 14, 20, 0, 'Asia/Jakarta')->utc()])->save();

        $geo2025 = LaporanGeolistrik::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'id'                => 'GEO250800098',
            'deskripsi'         => 'Geolistrik 2025',
            'alamat_lokasi'     => 'RT 06',
            'foto'              => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7026, -8.1726), 4326)"),
            'tanggal_pelaporan' => '2025-08-05',
        ]);
        $geo2025->forceFill(['created_at' => Carbon::create(2025, 8, 5, 11, 0, 0, 'Asia/Jakarta')->utc()])->save();

        $svg2025 = SurveiGeolistrik::create([
            'id_laporan_geolistrik' => $geo2025->id,
            'id_petugas'            => $this->warga->id,
            'tanggal_survei'        => '2025-08-08',
            'catatan_hasil'         => 'Survei 2025',
        ]);
        $tma2025 = TitikMataAir::create([
            'id_survei_geolistrik' => $svg2025->id,
            'lokasi'               => DB::raw("ST_SetSRID(ST_MakePoint(113.7027, -8.1727), 4326)"),
            'foto_scan'            => 'scan2025.webp',
            'keterangan'           => 'Mata air 2025',
        ]);
        $tma2025->forceFill(['created_at' => Carbon::create(2025, 8, 8, 13, 25, 0, 'Asia/Jakarta')->utc()])->save();

        $res2025 = $this->getJson('/api/v1/peta/laporan-daerah?tahun=2025');
        $res2025->assertOk();

        $kkr2025Features = collect($res2025->json('data.layers.kekeringan.features'));
        $drp2025Features = collect($res2025->json('data.layers.droping_air.features'));
        $mataAir2025Features = collect($res2025->json('data.layers.titik_mata_air.features'));

        $feat2025 = $kkr2025Features->firstWhere('properties.id', IdMaskingService::mask($kkr2025->id));
        $this->assertNotNull($feat2025);
        $this->assertSame('2025-12-31', $feat2025['properties']['tanggal_pelaporan']);
        $this->assertSame($wib2025Akhir->toJSON(), $feat2025['properties']['created_at']);
        $this->assertNull($kkr2025Features->firstWhere('properties.id', IdMaskingService::mask($kkr2026Pagi->id)));
        $this->assertNotNull($drp2025Features->firstWhere('properties.id', IdMaskingService::mask($drp2025->id)));
        $this->assertNull($drp2025Features->firstWhere('properties.id', IdMaskingService::mask($drp2026->id)));
        $this->assertNotNull($mataAir2025Features->firstWhere('properties.id', IdMaskingService::mask($tma2025->id)));
        $this->assertNotNull($mataAir2025Features->firstWhere('properties.id', IdMaskingService::mask($geo2025->id)));

        // Panggil tahun=2026 segera setelahnya untuk verifikasi isolasi cache antar-tahun
        $res2026 = $this->getJson('/api/v1/peta/laporan-daerah?tahun=2026');
        $res2026->assertOk();

        $kkr2026Features = collect($res2026->json('data.layers.kekeringan.features'));
        $drp2026Features = collect($res2026->json('data.layers.droping_air.features'));
        $mataAir2026Features = collect($res2026->json('data.layers.titik_mata_air.features'));

        $feat2026Sore = $kkr2026Features->firstWhere('properties.id', IdMaskingService::mask($kkr2026Sore->id));
        $this->assertNotNull($feat2026Sore);
        $this->assertSame('2026-01-01', $feat2026Sore['properties']['tanggal']);
        $this->assertSame($wib2026Sore->toJSON(), $feat2026Sore['properties']['created_at']);
        $this->assertNotNull($kkr2026Features->firstWhere('properties.id', IdMaskingService::mask($kkr2026Pagi->id)));
        $this->assertNull($kkr2026Features->firstWhere('properties.id', IdMaskingService::mask($kkr2025->id)));
        $this->assertNotNull($drp2026Features->firstWhere('properties.id', IdMaskingService::mask($drp2026->id)));
        $this->assertNull($drp2026Features->firstWhere('properties.id', IdMaskingService::mask($drp2025->id)));
        $this->assertNull($mataAir2026Features->firstWhere('properties.id', IdMaskingService::mask($tma2025->id)));

        // Verifikasi urutan berdasarkan jam pada tanggal yang sama di endpoint sebaran-kekeringan
        $sebaran2026 = $this->getJson('/api/v1/peta/sebaran-kekeringan?tahun=2026');
        $sebaran2026->assertOk();
        $idsOrdered = collect($sebaran2026->json('features'))->pluck('properties.id')->values();
        $idxSore = $idsOrdered->search(IdMaskingService::mask($kkr2026Sore->id));
        $idxPagi = $idsOrdered->search(IdMaskingService::mask($kkr2026Pagi->id));
        $this->assertIsInt($idxSore);
        $this->assertIsInt($idxPagi);
        $this->assertLessThan($idxPagi, $idxSore);

        $this->getJson('/api/v1/peta/laporan-daerah?tahun=abc')->assertStatus(422);
    }

    public function test_peta_hanya_membuka_ringkasan_survei_kekeringan_setelah_status_diterima(): void
    {
        $admin = User::updateOrCreate(
            ['id' => 'ADM-MAP-002'],
            [
                'nama_panjang' => 'Admin Peta Survei',
                'email'        => 'admin.peta.survei@example.com',
                'password'     => 'Password123',
                'nik'          => '3509010000000199',
                'alamat'       => 'Kantor BPBD',
                'no_hp'        => '081234567199',
                'id_role'      => User::ROLE_ADMIN,
                'id_desa'      => $this->desaId,
                'is_active'    => true,
            ]
        );

        $laporan = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'deskripsi'         => 'Kekeringan uji popup survei peta',
            'alamat_lokasi'     => 'RT 09',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7035, -8.1735), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $service = app(KekeringanService::class);
        $service->berikanFeedback(
            $laporan,
            [
                'tahap_feedback' => 'screening_awal',
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Lolos screening awal.',
            ],
            $admin
        );

        $dokFile = \Illuminate\Http\UploadedFile::fake()->image('dok_survei_peta.webp', 640, 480);
        $service->simpanSurvei(
            [
                'id_laporan'         => $laporan->id,
                'tanggal_survei'     => now()->toDateString(),
                'kondisi_kekeringan' => 'Kritis',
                'hasil_survei'       => 'Sumur gali mengering 80 persen.',
                'rekomendasi'        => 'Droping air 5000L per 2 hari.',
            ],
            $admin,
            $dokFile
        );

        $maskedId = IdMaskingService::mask($laporan->id);

        // Selama status masih 'dalam_survei', hasil survei & pesan feedback internal belum dibuka ke peta publik
        $beforeAcc = $this->getJson('/api/v1/peta/sebaran-kekeringan')->assertOk();
        $featBefore = collect($beforeAcc->json('features'))->firstWhere('properties.id', $maskedId);
        $this->assertNotNull($featBefore);
        $this->assertSame('dalam_survei', $featBefore['properties']['status_laporan']);
        $this->assertNull($featBefore['properties']['kondisi_survei']);
        $this->assertNull($featBefore['properties']['hasil_survei']);
        $this->assertNull($featBefore['properties']['dokumentasi_survei_url']);

        // Setelah keputusan akhir diterima, popup peta publik menampilkan hasil survei
        $service->berikanFeedback(
            $laporan->fresh(),
            [
                'tahap_feedback' => 'keputusan_akhir',
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Survei valid dan disetujui untuk penanganan.',
            ],
            $admin
        );

        $afterAcc = $this->getJson('/api/v1/peta/sebaran-kekeringan')->assertOk();
        $featAfter = collect($afterAcc->json('features'))->firstWhere('properties.id', $maskedId);
        $this->assertNotNull($featAfter);
        $this->assertSame('diterima', $featAfter['properties']['status_laporan']);
        $this->assertSame('Kritis', $featAfter['properties']['kondisi_survei']);
        $this->assertSame('Sumur gali mengering 80 persen.', $featAfter['properties']['hasil_survei']);
        $this->assertSame('Droping air 5000L per 2 hari.', $featAfter['properties']['rekomendasi']);
        $this->assertNotNull($featAfter['properties']['dokumentasi_survei_url']);
        $this->assertSame('Survei valid dan disetujui untuk penanganan.', $featAfter['properties']['pesan_feedback']);
    }

    public function test_layer_geolistrik_menampilkan_status_diproses_dan_gabungan_nama_tim_dari_pivot(): void
    {
        $petugas1 = User::create([
            'id'           => 'PTG-PETA-001',
            'nama_panjang' => 'Budi Peta',
            'email'        => 'budi.peta@example.com',
            'password'     => 'Password123',
            'nik'          => '3509010000000971',
            'alamat'       => 'Posko BPBD',
            'no_hp'        => '081234560971',
            'id_role'      => User::ROLE_PETUGAS,
            'id_desa'      => $this->desaId,
            'is_active'    => true,
        ]);

        $petugas2 = User::create([
            'id'           => 'PTG-PETA-002',
            'nama_panjang' => 'Agus Peta',
            'email'        => 'agus.peta@example.com',
            'password'     => 'Password123',
            'nik'          => '3509010000000972',
            'alamat'       => 'Posko BPBD',
            'no_hp'        => '081234560972',
            'id_role'      => User::ROLE_PETUGAS,
            'id_desa'      => $this->desaId,
            'is_active'    => true,
        ]);

        $laporanGeo = LaporanGeolistrik::create([
            'id'                => 'GEO261200077',
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'deskripsi'         => 'Permohonan geolistrik pivot peta',
            'alamat_lokasi'     => 'Kaliwates Jember',
            'foto'              => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7044, -8.1744), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $laporanGeo->timPetugas()->sync([
            $petugas1->id => ['ditugaskan_oleh' => $this->warga->id],
            $petugas2->id => ['ditugaskan_oleh' => $this->warga->id],
        ]);

        $res = $this->getJson('/api/v1/peta/laporan-daerah')->assertOk();
        $feat = collect($res->json('data.layers.titik_mata_air.features'))
            ->firstWhere('properties.id', IdMaskingService::mask($laporanGeo->id));

        $this->assertNotNull($feat);
        $this->assertSame('diproses', $feat['properties']['status_laporan']);
        $this->assertStringContainsString('Agus Peta', $feat['properties']['nama_petugas']);
        $this->assertStringContainsString('Budi Peta', $feat['properties']['nama_petugas']);
    }

    public function test_feed_peta_mengembalikan_foto_thumbnail_terpisah_bila_file_thumbnail_tersedia(): void
    {
        $fileStorage = app(FileStorageService::class);
        $fakeFoto = \Illuminate\Http\UploadedFile::fake()->image('lahan_geo.jpg', 900, 700);
        $storedPath = $fileStorage->storeImage($fakeFoto, FileStorageService::DIR_LAPORAN_GEOLISTRIK);

        $laporanGeo = LaporanGeolistrik::create([
            'id'                => 'GEO261200088',
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'deskripsi'         => 'Permohonan geolistrik dengan foto dan thumbnail',
            'alamat_lokasi'     => 'Kaliwates Jember',
            'foto'              => [$storedPath],
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7055, -8.1755), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $res = $this->getJson('/api/v1/peta/laporan-daerah')->assertOk();
        $feat = collect($res->json('data.layers.titik_mata_air.features'))
            ->firstWhere('properties.id', IdMaskingService::mask($laporanGeo->id));

        $this->assertNotNull($feat);
        $this->assertSame($fileStorage->url($storedPath), $feat['properties']['foto']);
        $this->assertSame($fileStorage->thumbnailUrl($storedPath), $feat['properties']['foto_thumbnail']);
        $this->assertStringContainsString('/thumbs/', $feat['properties']['foto_thumbnail']);
        $this->assertNotSame($feat['properties']['foto'], $feat['properties']['foto_thumbnail']);
    }
}
