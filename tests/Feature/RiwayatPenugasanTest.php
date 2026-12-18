<?php

namespace Tests\Feature;

use App\Services\IdMaskingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\DropingAir\LaporanDropingAir;
use Modules\Laporan\Models\DropingAir\StatusPengaduan;
use Modules\Laporan\Models\Geolistrik\LaporanGeolistrik;
use Modules\Laporan\Models\Kekeringan\FeedbackLaporan;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use Modules\Laporan\Models\RiwayatPenugasan;
use Tests\TestCase;

class RiwayatPenugasanTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $warga;

    protected User $petugas1;

    protected User $petugas2;

    protected User $petugas3;

    protected User $petugasLain;

    protected string $desaId = '35.09.08.2004';

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement("
            INSERT INTO kecamatan (id, nama_kecamatan, lokasi)
            VALUES (
                '35.09.08',
                'Puger',
                ST_Multi(ST_GeomFromText('POLYGON((113.45 -8.38, 113.50 -8.38, 113.50 -8.34, 113.45 -8.34, 113.45 -8.38))', 4326))
            )
        ");

        DB::statement("
            INSERT INTO desa (id, id_kecamatan, nama_desa, lokasi)
            VALUES (
                '{$this->desaId}',
                '35.09.08',
                'Puger Kulon',
                ST_Multi(ST_GeomFromText('POLYGON((113.46 -8.37, 113.49 -8.37, 113.49 -8.35, 113.46 -8.35, 113.46 -8.37))', 4326))
            )
        ");

        $this->admin = $this->createUser('ADM2612000001', 'Admin BPBD Uji', 'adm.riwayat@example.com', User::ROLE_ADMIN, '3509019999990001', '081299990001');
        $this->warga = $this->createUser('WRG2612000001', 'Warga Uji', 'wrg.riwayat@example.com', User::ROLE_WARGA, '3509019999990002', '081299990002');
        $this->petugas1 = $this->createUser('PTG2612000001', 'Petugas Satu', 'ptg1.riwayat@example.com', User::ROLE_PETUGAS, '3509019999990003', '081299990003');
        $this->petugas2 = $this->createUser('PTG2612000002', 'Petugas Dua', 'ptg2.riwayat@example.com', User::ROLE_PETUGAS, '3509019999990004', '081299990004');
        $this->petugas3 = $this->createUser('PTG2612000003', 'Petugas Tiga', 'ptg3.riwayat@example.com', User::ROLE_PETUGAS, '3509019999990005', '081299990005');
        $this->petugasLain = $this->createUser('PTG2612000004', 'Petugas Luar Tim', 'ptg4.riwayat@example.com', User::ROLE_PETUGAS, '3509019999990006', '081299990006');
    }

    private function createUser(
        string $id,
        string $nama,
        string $email,
        string $role,
        string $nik,
        string $noHp
    ): User {
        return User::create([
            'id' => $id,
            'nama_panjang' => $nama,
            'email' => $email,
            'password' => 'Password123',
            'nik' => $nik,
            'alamat' => 'Jember',
            'no_hp' => $noHp,
            'id_role' => $role,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);
    }

    public function test_penugasan_dan_pergantian_tim_mencatat_riwayat_rwp_tanpa_duplikat(): void
    {
        $this->assertFalse(Schema::hasTable('notifications'));
        $this->assertTrue(Schema::hasTable('riwayat_penugasan_petugas'));

        $laporan = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => StatusPengaduan::MENUNGGU,
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Butuh distribusi air bersih segera.',
            'alamat_lokasi' => 'Dusun Krajan RT 01',
            'volume_air' => 4000,
            'foto' => ['laporan/droping-air/dummy-drp-01.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.4730, -8.3642), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        // 1. ACC awal melalui feedback dengan [P1, P2]
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$laporan->id}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Disetujui awal dan tim ditugaskan.',
                'petugas_ids' => [$this->petugas1->id, $this->petugas2->id],
            ])
            ->assertStatus(201);

        $this->assertDatabaseCount('riwayat_penugasan_petugas', 1);
        $firstHistory = RiwayatPenugasan::firstOrFail();
        $this->assertMatchesRegularExpression('/^RWP\d{9}$/', $firstHistory->id);
        $this->assertSame(RiwayatPenugasan::SUMBER_FEEDBACK, $firstHistory->sumber);
        $this->assertSame([$this->petugas1->id, $this->petugas2->id], $firstHistory->petugas_ids);

        // 2. Pergantian tim melalui /tugaskan ke [P2, P3]
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$laporan->id}/tugaskan", [
                'petugas_ids' => [$this->petugas2->id, $this->petugas3->id],
            ])
            ->assertOk();

        $this->assertDatabaseCount('riwayat_penugasan_petugas', 2);
        $activeIds = $laporan->fresh()->timPetugas()->pluck('users.id')->sort()->values()->all();
        $this->assertSame([$this->petugas2->id, $this->petugas3->id], $activeIds);

        // 3. Submit ulang /tugaskan dengan tim yang sama persis [P2, P3] tidak membuat riwayat duplikat
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$laporan->id}/tugaskan", [
                'petugas_ids' => [$this->petugas3->id, $this->petugas2->id],
            ])
            ->assertOk();

        $this->assertDatabaseCount('riwayat_penugasan_petugas', 2);
    }

    public function test_petugas_dan_admin_dapat_melihat_serta_memfilter_history_penugasan(): void
    {
        $droping = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => StatusPengaduan::MENUNGGU,
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Permohonan droping untuk uji filter riwayat.',
            'alamat_lokasi' => 'Dusun Selatan',
            'volume_air' => 3000,
            'foto' => ['laporan/droping-air/dummy-drp-02.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.4730, -8.3642), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        $kekeringan = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'deskripsi' => 'Kekeringan sumur warga.',
            'alamat_lokasi' => 'Dusun Utara',
            'foto' => ['laporan/kekeringan/dummy-kkr-01.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.4740, -8.3650), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        FeedbackLaporan::create([
            'id_laporan' => $kekeringan->id,
            'id_validator' => $this->admin->id,
            'tahap_feedback' => 'screening_awal',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Lolos screening awal.',
        ]);

        $geolistrik = LaporanGeolistrik::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'deskripsi' => 'Permohonan geolistrik sumur bor.',
            'alamat_lokasi' => 'Dusun Timur',
            'foto' => ['laporan/geolistrik/dummy-geo-01.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.4750, -8.3660), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$droping->id}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'ACC awal',
                'petugas_ids' => [$this->petugas1->id, $this->petugas2->id],
            ])->assertStatus(201);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$droping->id}/tugaskan", [
                'petugas_ids' => [$this->petugas2->id, $this->petugas3->id],
            ])->assertOk();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-kekeringan/{$kekeringan->id}/tugaskan", [
                'petugas_ids' => [$this->petugas1->id, $this->petugas3->id],
            ])->assertOk();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-geolistrik/{$geolistrik->id}/tugaskan", [
                'petugas_ids' => [$this->petugas1->id, $this->petugas3->id],
            ])->assertOk();

        $maskedDropingId = IdMaskingService::mask($droping->id);
        $maskedPetugas1Id = IdMaskingService::mask($this->petugas1->id);

        // Admin filter lintas jenis laporan + id_petugas tersamar
        $adminList = $this->actingAs($this->admin)
            ->getJson("/api/v1/riwayat-penugasan?jenis_laporan=droping_air&id_petugas={$maskedPetugas1Id}")
            ->assertOk();

        $this->assertCount(1, $adminList->json('data.data'));
        $item = $adminList->json('data.data.0');
        $this->assertSame($droping->id, $item['nomor_tiket']);
        $this->assertArrayNotHasKey('email', $item['penugas'] ?? []);
        $this->assertArrayNotHasKey('no_hp', $item['penugas'] ?? []);
        $this->assertArrayNotHasKey('petugas_ids', $item);

        // Petugas1 hanya melihat riwayat yang melibatkan dirinya & bisa memfilter berdasarkan jenis_laporan
        $this->actingAs($this->petugas1)
            ->getJson('/api/v1/riwayat-penugasan?jenis_laporan=kekeringan')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        // Petugas1 tetap bisa melihat riwayat per laporan meski sudah diganti ke [P2, P3]
        $this->actingAs($this->petugas1)
            ->getJson("/api/v1/laporan-droping-air/{$maskedDropingId}/riwayat-penugasan")
            ->assertOk()
            ->assertJsonCount(2, 'data.data');

        // Petugas yang tidak pernah terlibat mendapat 404
        $this->actingAs($this->petugasLain)
            ->getJson("/api/v1/laporan-droping-air/{$maskedDropingId}/riwayat-penugasan")
            ->assertStatus(404);

        // Warga ditolak 403
        $this->actingAs($this->warga)
            ->getJson('/api/v1/riwayat-penugasan')
            ->assertStatus(403);

        $this->actingAs($this->warga)
            ->getJson("/api/v1/laporan-droping-air/{$maskedDropingId}/riwayat-penugasan")
            ->assertStatus(403);
    }

    public function test_admin_dapat_mengelola_catatan_dan_menghapus_riwayat_tanpa_merusak_tim_aktif(): void
    {
        $laporan = LaporanDropingAir::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'id_status_pengaduan' => StatusPengaduan::MENUNGGU,
            'id_tujuan_droping' => 'TDA01',
            'deskripsi' => 'Uji pengelolaan riwayat oleh admin.',
            'alamat_lokasi' => 'Dusun Tengah',
            'volume_air' => 2500,
            'foto' => ['laporan/droping-air/dummy-drp-03.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.4730, -8.3642), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-droping-air/{$laporan->id}/tugaskan", [
                'petugas_ids' => [$this->petugas1->id, $this->petugas2->id],
            ])->assertOk();

        $riwayat = RiwayatPenugasan::firstOrFail();
        $maskedRiwayatId = IdMaskingService::mask($riwayat->id);

        // Petugas dan Warga tidak boleh edit atau hapus riwayat
        $this->actingAs($this->petugas1)
            ->putJson("/api/v1/riwayat-penugasan/{$maskedRiwayatId}", ['catatan' => 'Coba ubah'])
            ->assertStatus(403);

        $this->actingAs($this->petugas1)
            ->deleteJson("/api/v1/riwayat-penugasan/{$maskedRiwayatId}")
            ->assertStatus(403);

        $this->actingAs($this->warga)
            ->deleteJson("/api/v1/riwayat-penugasan/{$maskedRiwayatId}")
            ->assertStatus(403);

        // Admin perbarui catatan
        $this->actingAs($this->admin)
            ->putJson("/api/v1/riwayat-penugasan/{$maskedRiwayatId}", [
                'catatan' => 'Tim siap berangkat pukul 08.00 WIB.',
            ])
            ->assertOk()
            ->assertJsonPath('data.catatan', 'Tim siap berangkat pukul 08.00 WIB.');

        // Admin hapus (soft delete) entri riwayat tanpa menghapus tim aktif di tabel pivot
        $this->actingAs($this->admin)
            ->deleteJson("/api/v1/riwayat-penugasan/{$maskedRiwayatId}")
            ->assertOk();

        $this->assertSoftDeleted('riwayat_penugasan_petugas', ['id' => $riwayat->id]);
        $this->assertDatabaseHas('laporan_droping_air_petugas', [
            'id_laporan' => $laporan->id,
            'id_petugas' => $this->petugas1->id,
        ]);
        $this->assertDatabaseHas('log_aktivitas_admin', [
            'id_admin' => $this->admin->id,
            'aksi' => 'hapus_riwayat_penugasan',
        ]);
    }
}
