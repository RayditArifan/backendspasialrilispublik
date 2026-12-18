<?php

namespace Tests\Feature;

use App\Services\IdMaskingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\DropingAir\LaporanDropingAir;
use Modules\Laporan\Models\DropingAir\StatusPengaduan;
use Modules\MasterData\Database\Seeders\TujuanDropingAirSeeder;
use Tests\TestCase;

class LaporanDropingAirTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $warga;

    protected string $desaId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->desaId = '35.09.08.2004';
        DB::statement("
            INSERT INTO kecamatan (id, nama_kecamatan, lokasi)
            VALUES (
                '35.09.08',
                'Puger',
                ST_Multi(ST_GeomFromText('POLYGON((110.39 -7.82, 110.43 -7.82, 110.43 -7.78, 110.39 -7.78, 110.39 -7.82))', 4326))
            )
        ");

        DB::statement("
            INSERT INTO desa (id, id_kecamatan, nama_desa, lokasi)
            VALUES (
                '{$this->desaId}',
                '35.09.08',
                'Puger Kulon',
                ST_Multi(ST_GeomFromText('POLYGON((110.40 -7.81, 110.42 -7.81, 110.42 -7.79, 110.40 -7.79, 110.40 -7.81))', 4326))
            )
        ");

        $this->admin = User::create([
            'id' => 'ADM-DROP-001',
            'nama_panjang' => 'Admin BPBD Droping',
            'email' => 'admin.droping@example.com',
            'password' => 'Password123',
            'nik' => '3509018888880001',
            'alamat' => 'Kantor BPBD',
            'no_hp' => '081288880001',
            'id_role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->warga = User::create([
            'id' => 'WRG-DROP-001',
            'nama_panjang' => 'Warga Pemohon Droping',
            'email' => 'warga.droping@example.com',
            'password' => 'Password123',
            'nik' => '3509018888880002',
            'alamat' => 'Dusun Krajan RT 02 RW 01',
            'no_hp' => '081288880002',
            'id_role' => User::ROLE_WARGA,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);
    }

    public function test_publik_dapat_mengakses_master_data_tujuan_dan_status_droping(): void
    {
        $this->getJson('/api/v1/tujuan-droping-air')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(4, 'data')
            ->assertJsonFragment([
                'id' => 'TDA04',
                'nama_tujuan' => 'Peternakan',
            ]);

        $this->getJson('/api/v1/status-pengaduan')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_seeder_tujuan_droping_air_idempoten_dan_menghasilkan_empat_pilihan(): void
    {
        $this->seed(TujuanDropingAirSeeder::class);
        $this->seed(TujuanDropingAirSeeder::class);

        $this->assertDatabaseCount('tujuan_droping_air', 4);
        $this->assertDatabaseHas('tujuan_droping_air', [
            'id' => 'TDA04',
            'nama_tujuan' => 'Peternakan',
        ]);
    }

    public function test_warga_dapat_mengajukan_permohonan_droping_air(): void
    {
        $file = UploadedFile::fake()->image('bukti_kekeringan.jpg');

        $payload = [
            'id_tujuan_droping' => 'TDA01',
            'volume_air' => 5000,
            'deskripsi' => 'Sumur warga sudah kering total selama 2 minggu, membutuhkan 1 tangki air bersih.',
            'alamat_lokasi' => 'RT 02 RW 01 Desa Uji Droping',
            'id_desa' => $this->desaId,
            'lokasi' => [
                'type' => 'Point',
                'coordinates' => [110.4084, -7.8014],
            ],
            'foto' => [$file],
        ];

        $response = $this->actingAs($this->warga)
            ->postJson('/api/v1/laporan-droping-air', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id_user', $this->warga->id)
            ->assertJsonPath('data.id_status_pengaduan', 'SP01')
            ->assertJsonPath('data.volume_air', '5000.00');

        $this->assertDatabaseHas('laporan_droping_air', [
            'id_user' => $this->warga->id,
            'id_status_pengaduan' => 'SP01',
            'id_tujuan_droping' => 'TDA01',
        ]);
    }

    public function test_warga_hanya_melihat_permohonan_miliknya_sendiri(): void
    {
        // Buat laporan untuk warga ini
        $laporanSendiri = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => 'SP01',
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Kebutuhan warga sendiri',
            'alamat_lokasi' => 'Alamat sendiri',
            'volume_air' => 3000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        // Buat laporan user lain
        $userLain = User::create([
            'id' => 'WRG-DROP-002',
            'nama_panjang' => 'User Lain',
            'email' => 'user.lain@example.com',
            'password' => 'Password123',
            'nik' => '3509018888880099',
            'alamat' => 'Alamat Lain',
            'no_hp' => '081288880099',
            'id_role' => User::ROLE_WARGA,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $laporanUserLain = LaporanDropingAir::create([
            'id_user' => $userLain->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => 'SP01',
            'id_tujuan_droping' => 'TDA02',
            'deskripsi' => 'Kebutuhan user lain',
            'alamat_lokasi' => 'Alamat lain',
            'volume_air' => 2000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        $response = $this->actingAs($this->warga)
            ->getJson('/api/v1/laporan-droping-air');

        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();

        $this->assertContains(IdMaskingService::mask($laporanSendiri->id), $ids);
        $this->assertNotContains(IdMaskingService::mask($laporanUserLain->id), $ids);
    }

    public function test_admin_bpbd_dapat_memverifikasi_dan_menyetujui_droping_air(): void
    {
        $laporan = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => 'SP01',
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Perlu bantuan tangki air',
            'alamat_lokasi' => 'RT 01',
            'volume_air' => 5000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        $dummyPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $lampiran = UploadedFile::fake()->createWithContent('surat_perintah_tugas.pdf', $dummyPdf);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$laporan->id}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Permohonan disetujui. 1 armada truk tangki kapasitas 5000L dijadwalkan meluncur besok pukul 09.00 WIB.',
                'volume_air' => 5000,
                'lampiran' => [$lampiran],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status_laporan', 'SP02');

        $this->assertDatabaseHas('laporan_droping_air', [
            'id' => $laporan->id,
            'id_status_pengaduan' => 'SP02',
        ]);

        $this->assertDatabaseHas('feedback_droping_air', [
            'id_laporan_droping' => $laporan->id,
            'id_validator' => $this->admin->id,
            'jenis_feedback' => 'diterima',
            'volume_air' => 5000,
        ]);
    }

    public function test_warga_dilarang_memberikan_feedback_verifikasi(): void
    {
        $laporan = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => 'SP01',
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Uji otorisasi feedback',
            'alamat_lokasi' => 'Alamat',
            'volume_air' => 1000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        $response = $this->actingAs($this->warga)
            ->postJson("/api/v1/laporan-droping-air/{$laporan->id}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Mencoba verifikasi sendiri',
            ]);

        $response->assertStatus(403);
    }

    public function test_permohonan_droping_air_memiliki_nomor_referensi_dan_dapat_diakses_via_nomor_referensi(): void
    {
        $payload = [
            'id_tujuan_droping' => 'TDA01',
            'volume_air' => 3000,
            'deskripsi' => 'Pengujian nomor referensi singkat permohonan droping air.',
            'alamat_lokasi' => 'RT 01 RW 01',
            'id_desa' => $this->desaId,
            'lokasi' => [
                'type' => 'Point',
                'coordinates' => [110.4084, -7.8014],
            ],
            'foto' => [UploadedFile::fake()->image('referensi_droping.jpg', 600, 400)],
        ];

        $createResponse = $this->actingAs($this->warga)
            ->postJson('/api/v1/laporan-droping-air', $payload);
        $createResponse->assertStatus(201);

        $maskedId = $createResponse->json('data.id');
        $id = IdMaskingService::unmask($maskedId);

        $this->assertNotEmpty($maskedId);
        $this->assertNotSame($id, $maskedId);
        $this->assertMatchesRegularExpression('/^DRP\d{9}$/', $id);
        $this->assertSame(12, strlen($id));

        // Detail via template ID tersamar maupun asli
        $detailResponse = $this->actingAs($this->warga)
            ->getJson("/api/v1/laporan-droping-air/{$maskedId}");
        $detailResponse->assertOk()
            ->assertJsonPath('data.id', $maskedId);

        // Filter via nomor referensi tersamar
        $listResponse = $this->actingAs($this->admin)
            ->getJson("/api/v1/laporan-droping-air?nomor_referensi={$maskedId}");
        $listResponse->assertOk();
        $this->assertCount(1, $listResponse->json('data.data'));
        $this->assertEquals($maskedId, $listResponse->json('data.data.0.id'));
    }

    public function test_multi_petugas_droping_air_tetap_dapat_diakses_setelah_status_selesai(): void
    {
        $petugas1 = User::create([
            'id' => 'PTG-DROP-001',
            'nama_panjang' => 'Petugas Droping 1',
            'email' => 'petugas.drop1@example.com',
            'password' => 'Password123',
            'nik' => '3509018888880101',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081288880101',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $petugas2 = User::create([
            'id' => 'PTG-DROP-002',
            'nama_panjang' => 'Petugas Droping 2',
            'email' => 'petugas.drop2@example.com',
            'password' => 'Password123',
            'nik' => '3509018888880102',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081288880102',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $laporan = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => 'SP01',
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Droping air multi petugas',
            'alamat_lokasi' => 'Dusun Krajan',
            'volume_air' => 5000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(110.4084, -7.8014), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        $maskedLaporanId = IdMaskingService::mask($laporan->id);

        // Feedback diterima dengan 2 petugas (dalam bentuk JSON string multipart-style)
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$maskedLaporanId}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => '2 petugas armada ditugaskan.',
                'petugas_ids' => json_encode([
                    IdMaskingService::mask($petugas1->id),
                    IdMaskingService::mask($petugas2->id),
                ], JSON_THROW_ON_ERROR),
            ])
            ->assertStatus(201);

        $this->actingAs($petugas2)
            ->getJson("/api/v1/laporan-droping-air/{$maskedLaporanId}")
            ->assertOk()
            ->assertJsonCount(2, 'data.tim_petugas');

        // Feedback selesai dengan array kosong [] tidak ditolak min:2 & tidak menghapus histori petugas
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$maskedLaporanId}/feedback", [
                'jenis_feedback' => 'selesai',
                'pesan_feedback' => 'Distribusi selesai.',
                'petugas_ids' => [],
            ])
            ->assertStatus(201);

        $listRes = $this->actingAs($petugas2)->getJson('/api/v1/laporan-droping-air')->assertOk();
        $row = collect($listRes->json('data.data'))->firstWhere('id', $maskedLaporanId);
        $this->assertNotNull($row);
        $this->assertCount(2, $row['tim_petugas']);
        $this->assertArrayNotHasKey('pivot', $row['tim_petugas'][0]);

        // Endpoint /tugaskan mewajibkan minimal 2 petugas dan mengganti (sync) tim
        $petugas3 = User::create([
            'id' => 'PTG-DRP-003',
            'nama_panjang' => 'Petugas Droping 3',
            'email' => 'petugas.drop3@example.com',
            'password' => 'Password123',
            'nik' => '3509018888880103',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081288880103',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$maskedLaporanId}/tugaskan", [
                'petugas_ids' => [IdMaskingService::mask($petugas1->id)],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['petugas_ids']);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$maskedLaporanId}/tugaskan", [
                'petugas_ids' => [
                    IdMaskingService::mask($petugas1->id),
                    IdMaskingService::mask($petugas3->id),
                ],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.tim_petugas');

        $this->assertDatabaseMissing('laporan_droping_air_petugas', [
            'id_laporan' => $laporan->id,
            'id_petugas' => $petugas2->id,
        ]);
    }

    public function test_hanya_admin_bpbd_yang_boleh_meng_acc_volume_air_droping_air(): void
    {
        $superAdmin = User::create([
            'id' => 'SAD-DRP-001',
            'nama_panjang' => 'Super Admin Droping',
            'email' => 'sadmin.drop@example.com',
            'password' => 'Password123',
            'nik' => '3509018888880201',
            'alamat' => 'BPBD Jember',
            'no_hp' => '081288880201',
            'id_role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $laporan = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => StatusPengaduan::MENUNGGU,
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Butuh 5000L air',
            'alamat_lokasi' => 'Kaliwates',
            'volume_air' => 5000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now()->toDateString(),
        ]);

        $maskedId = IdMaskingService::mask($laporan->id);

        // Super Admin tidak boleh meng-ACC volume_air (hanya adm)
        $this->actingAs($superAdmin)
            ->postJson("/api/v1/laporan-droping-air/{$maskedId}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Mencoba ACC sebagai super admin',
                'volume_air' => 3500,
            ])
            ->assertStatus(403);

        // Warga juga ditolak 403
        $this->actingAs($this->warga)
            ->postJson("/api/v1/laporan-droping-air/{$maskedId}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Mencoba ACC sebagai warga',
                'volume_air' => 3500,
            ])
            ->assertStatus(403);

        // Admin BPBD (adm) berhasil ACC dan mencatat volume_air disetujui ke feedback_droping_air
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$maskedId}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Disetujui 3500L sesuai kapasitas armada.',
                'volume_air' => 3500,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.feedback.volume_air', '3500.00');
    }

    public function test_rekap_volume_air_menghitung_total_yang_di_acc_admin(): void
    {
        // 1. SP02 (ACC Admin dengan revisi volume 3500 dari pengajuan 5000)
        $lap1 = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => StatusPengaduan::MENUNGGU,
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Permohonan 1',
            'alamat_lokasi' => 'Kaliwates',
            'volume_air' => 5000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now()->toDateString(),
        ]);
        $this->actingAs($this->admin)->postJson('/api/v1/laporan-droping-air/'.IdMaskingService::mask($lap1->id).'/feedback', [
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'ACC 3500L',
            'volume_air' => 3500,
        ])->assertStatus(201);

        // 2. SP03 (ACC selesai tanpa mengubah volume -> fallback ke 4000)
        $lap2 = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => StatusPengaduan::MENUNGGU,
            'id_tujuan_droping' => 'TDA02',
            'deskripsi' => 'Permohonan 2',
            'alamat_lokasi' => 'Kaliwates',
            'volume_air' => 4000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now()->toDateString(),
        ]);
        $this->actingAs($this->admin)->postJson('/api/v1/laporan-droping-air/'.IdMaskingService::mask($lap2->id).'/feedback', [
            'jenis_feedback' => 'selesai',
            'pesan_feedback' => 'Selesai disalurkan 4000L',
        ])->assertStatus(201);

        // 3. SP01 Menunggu & SP04 Ditolak -> TIDAK boleh masuk rekap
        LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => StatusPengaduan::MENUNGGU,
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Masih menunggu',
            'alamat_lokasi' => 'Kaliwates',
            'volume_air' => 9000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now()->toDateString(),
        ]);

        $lapDitolak = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => StatusPengaduan::MENUNGGU,
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Akan ditolak',
            'alamat_lokasi' => 'Kaliwates',
            'volume_air' => 8000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now()->toDateString(),
        ]);
        $this->actingAs($this->admin)->postJson('/api/v1/laporan-droping-air/'.IdMaskingService::mask($lapDitolak->id).'/feedback', [
            'jenis_feedback' => 'ditolak',
            'pesan_feedback' => 'Ditolak',
        ])->assertStatus(201);

        // Warga ditolak 403
        $this->actingAs($this->warga)->getJson('/api/v1/laporan-droping-air/rekap-volume')->assertStatus(403);

        // Admin sukses melihat rekap: 3500 + 4000 = 7500 disetujui (diajukan: 5000 + 4000 = 9000)
        $res = $this->actingAs($this->admin)->getJson('/api/v1/laporan-droping-air/rekap-volume');
        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total_permohonan', 2)
            ->assertJsonPath('data.total_volume_diajukan', 9000)
            ->assertJsonPath('data.total_volume_disetujui', 7500)
            ->assertJsonPath('data.rincian_status.SP02.volume_disetujui', 3500)
            ->assertJsonPath('data.rincian_status.SP03.volume_disetujui', 4000);
    }

    public function test_alur_lengkap_petugas_survei_droping_air_hingga_admin_acc_volume(): void
    {
        $petugas1 = User::create([
            'id' => 'PTG-SRV-001',
            'nama_panjang' => 'Petugas Survei 1',
            'email' => 'petugas.srv1@example.com',
            'password' => 'Password123',
            'nik' => '3509018888880301',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081288880301',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $petugas2 = User::create([
            'id' => 'PTG-SRV-002',
            'nama_panjang' => 'Petugas Survei 2',
            'email' => 'petugas.srv2@example.com',
            'password' => 'Password123',
            'nik' => '3509018888880302',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081288880302',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $petugasLain = User::create([
            'id' => 'PTG-SRV-003',
            'nama_panjang' => 'Petugas Lain',
            'email' => 'petugas.srv3@example.com',
            'password' => 'Password123',
            'nik' => '3509018888880303',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081288880303',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        // 1. Warga mengajukan permohonan droping air 5000L (SP01)
        $laporan = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => StatusPengaduan::MENUNGGU,
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Butuh droping air untuk 40 KK',
            'alamat_lokasi' => 'Kaliwates',
            'volume_air' => 5000,
            'foto' => ['laporan/droping-air/dummy-drp.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now()->toDateString(),
        ]);

        $maskedId = IdMaskingService::mask($laporan->id);

        // 2. Admin menyetujui tahap awal (SP02) + menugaskan 2 petugas
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$maskedId}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Lanjut survei lapangan oleh tim petugas.',
                'petugas_ids' => [
                    IdMaskingService::mask($petugas1->id),
                    IdMaskingService::mask($petugas2->id),
                ],
            ])
            ->assertStatus(201);

        // 3. Petugas yang tidak ditugaskan ditolak 403
        $this->actingAs($petugasLain)
            ->postJson("/api/v1/laporan-droping-air/{$maskedId}/survei", [
                'kondisi_lapangan' => 'Cukup',
                'hasil_survei' => 'Tidak berhak survei',
            ])
            ->assertStatus(403);

        // 4. Petugas anggota tim menginput hasil survei + rekomendasi 4000L
        $dok = UploadedFile::fake()->image('survei_droping.png', 800, 600);
        $surveiRes = $this->actingAs($petugas1)
            ->post("/api/v1/laporan-droping-air/{$maskedId}/survei", [
                'tanggal_survei' => now()->toDateString(),
                'kondisi_lapangan' => 'Akses tangki lancar, tandon kapasitas 4.000L.',
                'hasil_survei' => '40 KK terdampak, tandon siap diisi.',
                'rekomendasi_volume_air' => 4000,
                'rekomendasi' => 'Kirim 4.000 liter.',
                'dokumentasi' => $dok,
            ]);

        $surveiRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.rekomendasi_volume_air', '4000.00')
            ->assertJsonPath('data.lokasi_parsed.type', 'Point');
        $this->assertNotNull($surveiRes->json('data.dokumentasi_url'));
        $this->assertNotNull($surveiRes->json('data.dokumentasi_thumbnail_url'));
        $this->assertStringContainsString('/thumbs/', (string) $surveiRes->json('data.dokumentasi_thumbnail_url'));
        $this->assertStringEndsWith('.webp', (string) $surveiRes->json('data.dokumentasi'));

        // Anti-double-submit: survei kedua ditolak 422
        $this->actingAs($petugas2)
            ->postJson("/api/v1/laporan-droping-air/{$maskedId}/survei", [
                'kondisi_lapangan' => 'Duplikat',
                'hasil_survei' => 'Mencoba submit ulang',
            ])
            ->assertStatus(422);

        // 5. Admin menentukan ACC akhir (selesai -> SP03) dan warga melihat hasilnya tanpa lampiran internal
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$maskedId}/feedback", [
                'jenis_feedback' => 'selesai',
                'pesan_feedback' => 'Disetujui sesuai hasil survei petugas.',
                'petugas_ids' => [],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.feedback.volume_air', '4000.00');

        // Permohonan yang sudah SP03 (selesai) tidak boleh diverifikasi ulang (422)
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$maskedId}/feedback", [
                'jenis_feedback' => 'ditolak',
                'pesan_feedback' => 'Mencoba membatalkan yang sudah selesai',
            ])
            ->assertStatus(422);

        $detailWarga = $this->actingAs($this->warga)
            ->getJson("/api/v1/laporan-droping-air/{$maskedId}")
            ->assertOk();

        $detailWarga->assertJsonPath('data.id_status_pengaduan', StatusPengaduan::SELESAI)
            ->assertJsonCount(1, 'data.survei_lapangan')
            ->assertJsonPath('data.survei_lapangan.0.rekomendasi_volume_air', '4000.00')
            ->assertJsonPath('data.survei_lapangan.0.lokasi_parsed.type', 'Point');
        $this->assertArrayNotHasKey('lampiran', $detailWarga->json('data.feedbacks.0'));

        // Verifikasi endpoint list warga: latest_feedback tanpa lampiran & latest_survei ringkas dengan ID ter-mask + thumbnail
        $listWarga = $this->actingAs($this->warga)
            ->getJson('/api/v1/laporan-droping-air')
            ->assertOk();
        $rowWarga = collect($listWarga->json('data.data'))->firstWhere('id', $maskedId);
        $this->assertNotNull($rowWarga);
        $this->assertArrayNotHasKey('lampiran', $rowWarga['latest_feedback']);
        $this->assertSame('4000.00', $rowWarga['latest_feedback']['volume_air']);
        $this->assertSame(IdMaskingService::mask($this->admin->id), $rowWarga['latest_feedback']['id_validator']);
        $this->assertSame($maskedId, $rowWarga['latest_survei']['id_laporan_droping']);
        $this->assertSame(IdMaskingService::mask($petugas1->id), $rowWarga['latest_survei']['id_petugas']);
        $this->assertNotNull($rowWarga['latest_survei']['dokumentasi_url']);
        $this->assertStringContainsString('/thumbs/', (string) $rowWarga['latest_survei']['dokumentasi_thumbnail_url']);
        $this->assertArrayNotHasKey('hasil_survei', $rowWarga['latest_survei']);
        $this->assertArrayNotHasKey('rekomendasi', $rowWarga['latest_survei']);
        $this->assertArrayNotHasKey('lokasi', $rowWarga['latest_survei']);
    }

    public function test_permohonan_droping_air_tanpa_foto_dan_foto_url_ditolak_422(): void
    {
        $payload = [
            'id_tujuan_droping' => 'TDA01',
            'volume_air' => 5000,
            'deskripsi' => 'Permohonan droping air tanpa foto.',
            'id_desa' => $this->desaId,
            'foto_url' => [],
        ];

        $this->actingAs($this->warga)
            ->postJson('/api/v1/laporan-droping-air', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['foto', 'foto_url']);
    }

    public function test_warga_dapat_mengajukan_permohonan_droping_air_dengan_foto_url_saja(): void
    {
        $payload = [
            'id_tujuan_droping' => 'TDA01',
            'volume_air' => 5000,
            'deskripsi' => 'Permohonan droping air menyertakan foto_url eksternal.',
            'id_desa' => $this->desaId,
            'foto_url' => ['https://example.com/tandon.webp'],
        ];

        $this->actingAs($this->warga)
            ->postJson('/api/v1/laporan-droping-air', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.foto.0', 'https://example.com/tandon.webp');
    }
}
