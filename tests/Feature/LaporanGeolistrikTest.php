<?php

namespace Tests\Feature;

use App\Services\IdMaskingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\Geolistrik\LaporanGeolistrik;
use Modules\Laporan\Models\Geolistrik\SurveiGeolistrik;
use Modules\Laporan\Models\Geolistrik\TitikMataAir;
use Tests\TestCase;

class LaporanGeolistrikTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $petugas;
    private User $warga;
    private string $desaId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        // Setup wilayah dummy
        $kecamatanId = '35.09.08';
        DB::table('kecamatan')->insert([
            'id' => $kecamatanId,
            'nama_kecamatan' => 'Kaliwates',
            'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->desaId = '35.09.08.2001';
        DB::table('desa')->insert([
            'id' => $this->desaId,
            'id_kecamatan' => $kecamatanId,
            'nama_desa' => 'Desa Uji Geolistrik',
            'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->admin = User::create([
            'id' => 'ADM-GEO-001',
            'nama_panjang' => 'Admin BPBD Geolistrik',
            'email' => 'admin.geo@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000081',
            'alamat' => 'Kantor BPBD Jember',
            'no_hp' => '081234567881',
            'id_role' => User::ROLE_ADMIN,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $this->petugas = User::create([
            'id' => 'PTG-GEO-001',
            'nama_panjang' => 'Petugas Geolistrik',
            'email' => 'petugas.geo@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000082',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081234567882',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $this->warga = User::create([
            'id' => 'WRG-GEO-001',
            'nama_panjang' => 'Warga Pemohon Geolistrik',
            'email' => 'warga.geo@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000083',
            'alamat' => 'Dusun Krajan',
            'no_hp' => '081234567883',
            'id_role' => User::ROLE_WARGA,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);
    }

    public function test_warga_dapat_mengajukan_permohonan_survei_geolistrik(): void
    {
        $foto = UploadedFile::fake()->image('lokasi_target.jpg', 600, 400);

        $payload = [
            'deskripsi' => 'Kawasan rawan kekeringan menahun, dimohon survei geolistrik untuk titik sumur bor.',
            'alamat_lokasi' => 'RT 03 RW 02 Dusun Krajan',
            'id_desa' => $this->desaId,
            'lokasi' => [
                'type' => 'Point',
                'coordinates' => [113.7000, -8.1700],
            ],
            'foto' => [$foto],
        ];

        $response = $this->actingAs($this->warga)
            ->postJson('/api/v1/laporan-geolistrik', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id_user', $this->warga->id);

        $maskedId = $response->json('data.id');
        $id = IdMaskingService::unmask($maskedId);
        $this->assertNotEmpty($maskedId);
        $this->assertNotSame($id, $maskedId);
        $this->assertMatchesRegularExpression('/^GEO\d{9}$/', $id);
        $this->assertSame(12, strlen($id));

        $this->assertDatabaseHas('laporan_geolistrik', [
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id' => $id,
        ]);
    }

    public function test_warga_hanya_melihat_permohonan_geolistrik_miliknya_sendiri(): void
    {
        $laporanSendiri = LaporanGeolistrik::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id' => 'GEO260900001',
            'deskripsi' => 'Permohonan geolistrik warga sendiri',
            'alamat_lokasi' => 'Alamat sendiri',
            'foto' => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $userLain = User::create([
            'id' => 'WRG-GEO-002',
            'nama_panjang' => 'User Lain',
            'email' => 'user.lain.geo@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000084',
            'alamat' => 'Alamat Lain',
            'no_hp' => '081234567884',
            'id_role' => User::ROLE_WARGA,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $laporanUserLain = LaporanGeolistrik::create([
            'id_user' => $userLain->id,
            'id_desa' => $this->desaId,
            'id' => 'GEO260900002',
            'deskripsi' => 'Permohonan geolistrik user lain',
            'alamat_lokasi' => 'Alamat lain',
            'foto' => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $response = $this->actingAs($this->warga)
            ->getJson('/api/v1/laporan-geolistrik');

        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();

        $this->assertContains(IdMaskingService::mask($laporanSendiri->id), $ids);
        $this->assertNotContains(IdMaskingService::mask($laporanUserLain->id), $ids);
    }

    public function test_admin_bpbd_dapat_memberikan_feedback_pada_geolistrik(): void
    {
        $laporan = LaporanGeolistrik::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id' => 'GEO260900003',
            'deskripsi' => 'Permohonan siap ditelaah',
            'alamat_lokasi' => 'Lokasi RT 01',
            'foto' => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $dummyPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $lampiran = UploadedFile::fake()->createWithContent('surat_tugas_geolistrik.pdf', $dummyPdf);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-geolistrik/{$laporan->id}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Permohonan disetujui. Tim teknis ditugaskan survei resistivitas tanah minggu ini.',
                'lampiran' => [$lampiran],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.jenis_feedback', 'diterima');

        $this->assertDatabaseHas('feedback_geolistrik', [
            'id_laporan_geolistrik' => $laporan->id,
            'id_validator' => $this->admin->id,
            'jenis_feedback' => 'diterima',
        ]);
    }

    public function test_petugas_lapangan_dapat_menginput_survei_geolistrik_dan_titik_mata_air(): void
    {
        $laporan = LaporanGeolistrik::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id' => 'GEO260900004',
            'deskripsi' => 'Laporan siap disurvei lapangan',
            'alamat_lokasi' => 'Lokasi RT 02',
            'foto' => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);
        $laporan->timPetugas()->attach($this->petugas->id);

        $dummyDoc = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $dokumenScan = UploadedFile::fake()->createWithContent('grafik_resistivitas.pdf', $dummyDoc);

        $response = $this->actingAs($this->petugas)
            ->postJson("/api/v1/laporan-geolistrik/{$laporan->id}/survei", [
                'tanggal_survei' => '2026-09-29',
                'catatan_hasil' => 'Ditemukan lapisan akuifer air tanah potensial pada kedalaman 65 meter.',
                'dokumentasi' => $dokumenScan,
                'titik_mata_air' => [
                    [
                        'coordinates' => [113.7012, -8.1725],
                        'keterangan' => 'Rekomendasi titik bor utama sumur dalam (kedalaman 65m)',
                    ],
                ],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id_petugas', $this->petugas->id);

        $this->assertDatabaseHas('survei_geolistrik', [
            'id_laporan_geolistrik' => $laporan->id,
            'id_petugas' => $this->petugas->id,
        ]);

        $this->assertDatabaseHas('titik_mata_air', [
            'keterangan' => 'Rekomendasi titik bor utama sumur dalam (kedalaman 65m)',
        ]);
    }

    public function test_katalog_titik_mata_air_dapat_diakses_secara_publik(): void
    {
        $laporan = LaporanGeolistrik::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id' => 'GEO260900005',
            'deskripsi' => 'Uji katalog',
            'alamat_lokasi' => 'Lokasi Uji',
            'foto' => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);
        $laporan->timPetugas()->attach($this->petugas->id);

        $survei = SurveiGeolistrik::create([
            'id_laporan_geolistrik' => $laporan->id,
            'id_petugas' => $this->petugas->id,
            'tanggal_survei' => '2026-09-29',
            'catatan_hasil' => 'Hasil survei uji',
        ]);

        TitikMataAir::create([
            'id_survei_geolistrik' => $survei->id,
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7050, -8.1750), 4326)"),
            'foto_scan' => 'scan_test.webp',
            'keterangan' => 'Mata air alami debit 2 liter/detik',
        ]);

        // Akses tanpa login / public
        $response = $this->getJson('/api/v1/titik-mata-air');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $items = $response->json('data.data');
        $this->assertNotEmpty($items);
        $this->assertEquals('Mata air alami debit 2 liter/detik', $items[0]['keterangan']);
        $this->assertNotNull($items[0]['lokasi_parsed']);
        $this->assertArrayNotHasKey('waktu_input', $items[0]['survei_geolistrik']);
        $this->assertArrayNotHasKey('dokumentasi_url', $items[0]['survei_geolistrik']);

        // Saat kolom sumber ikut di-select (mis. detail permohonan), kedua accessor tetap tersedia
        $detailSurvei = $this->actingAs($this->admin)
            ->getJson('/api/v1/laporan-geolistrik/' . IdMaskingService::mask($laporan->id))
            ->assertOk()
            ->json('data.surveis.0');

        $this->assertNotNull($detailSurvei);
        $this->assertNotEmpty($detailSurvei['waktu_input']);
        $this->assertArrayHasKey('dokumentasi_url', $detailSurvei);
    }

    public function test_warga_dilarang_menginput_survei_geolistrik(): void
    {
        $laporan = LaporanGeolistrik::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id' => 'GEO260900006',
            'deskripsi' => 'Uji proteksi survei',
            'alamat_lokasi' => 'Alamat',
            'foto' => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);
        $laporan->timPetugas()->attach($this->petugas->id);

        $response = $this->actingAs($this->warga)
            ->postJson("/api/v1/laporan-geolistrik/{$laporan->id}/survei", [
                'tanggal_survei' => '2026-09-29',
                'catatan_hasil' => 'Warga mencoba input survei',
            ]);

        $response->assertStatus(403);
    }

    public function test_petugas_ditugaskan_via_petugas_ids_dapat_melihat_list_dan_menginput_survei_geolistrik(): void
    {
        $petugas2 = User::create([
            'id'           => 'PTG-GEO-002',
            'nama_panjang' => 'Petugas Geolistrik 2',
            'email'        => 'petugas.geo2@example.com',
            'password'     => 'Password123',
            'nik'          => '3509010000000182',
            'alamat'       => 'Posko BPBD',
            'no_hp'        => '081234567182',
            'id_role'      => User::ROLE_PETUGAS,
            'id_desa'      => $this->desaId,
            'is_active'    => true,
        ]);

        $petugas3 = User::create([
            'id'           => 'PTG-GEO-003',
            'nama_panjang' => 'Petugas Geolistrik 3',
            'email'        => 'petugas.geo3@example.com',
            'password'     => 'Password123',
            'nik'          => '3509010000000183',
            'alamat'       => 'Posko BPBD',
            'no_hp'        => '081234567183',
            'id_role'      => User::ROLE_PETUGAS,
            'id_desa'      => $this->desaId,
            'is_active'    => true,
        ]);

        $laporan = LaporanGeolistrik::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'id'                => 'GEO260900010',
            'deskripsi'         => 'Permohonan tim geolistrik multi petugas',
            'alamat_lokasi'     => 'Lokasi Uji Multi',
            'foto'              => ['laporan/geolistrik/dummy-geo.webp'],
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
            'tanggal_pelaporan' => now(),
        ]);

        $maskedGeoId = IdMaskingService::mask($laporan->id);
        $maskedPetugas1 = IdMaskingService::mask($this->petugas->id);
        $maskedPetugas2 = IdMaskingService::mask($petugas2->id);
        $maskedPetugas3 = IdMaskingService::mask($petugas3->id);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-geolistrik/{$maskedGeoId}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Tim geolistrik ditugaskan.',
                'petugas_ids'    => [$maskedPetugas1, $maskedPetugas2],
            ])
            ->assertStatus(201);

        $this->assertDatabaseCount('laporan_geolistrik_petugas', 2);

        $listRes = $this->actingAs($petugas2)->getJson('/api/v1/laporan-geolistrik')->assertOk();
        $row = collect($listRes->json('data.data'))->firstWhere('id', $maskedGeoId);
        $this->assertNotNull($row);
        $this->assertCount(2, $row['tim_petugas']);
        $this->assertArrayNotHasKey('pivot', $row['tim_petugas'][0]);

        $this->actingAs($petugas2)
            ->postJson("/api/v1/laporan-geolistrik/{$maskedGeoId}/survei", [
                'tanggal_survei' => '2026-09-29',
                'catatan_hasil'  => 'Akuifer terdeteksi oleh petugas ke-2.',
            ])
            ->assertStatus(201);

        // Submit survei kedua oleh rekan tim lain wajib ditolak 422
        $this->actingAs($this->petugas)
            ->postJson("/api/v1/laporan-geolistrik/{$maskedGeoId}/survei", [
                'tanggal_survei' => '2026-09-29',
                'catatan_hasil'  => 'Percobaan input ganda.',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id_laporan_geolistrik']);

        // Endpoint /tugaskan mewajibkan minimal 2 petugas dan mengganti (sync) tim sebelumnya
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-geolistrik/{$maskedGeoId}/tugaskan", [
                'petugas_ids' => [$maskedPetugas1],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['petugas_ids']);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-geolistrik/{$maskedGeoId}/tugaskan", [
                'petugas_ids' => [$maskedPetugas1, $maskedPetugas3],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.tim_petugas');

        $this->assertDatabaseMissing('laporan_geolistrik_petugas', [
            'id_laporan' => $laporan->id,
            'id_petugas' => $petugas2->id,
        ]);
    }

    public function test_permohonan_geolistrik_tanpa_foto_dan_foto_url_ditolak_422(): void
    {
        $payload = [
            'deskripsi' => 'Permohonan geolistrik tanpa foto.',
            'id_desa'   => $this->desaId,
            'foto_url'  => [],
        ];

        $this->actingAs($this->warga)
            ->postJson('/api/v1/laporan-geolistrik', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['foto', 'foto_url']);
    }

    public function test_warga_dapat_mengajukan_permohonan_geolistrik_dengan_foto_url_saja(): void
    {
        $payload = [
            'deskripsi' => 'Permohonan geolistrik menyertakan foto_url eksternal.',
            'id_desa'   => $this->desaId,
            'foto_url'  => ['https://example.com/lahan-geolistrik.webp'],
        ];

        $this->actingAs($this->warga)
            ->postJson('/api/v1/laporan-geolistrik', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.foto.0', 'https://example.com/lahan-geolistrik.webp');
    }
}
