<?php

namespace Tests\Feature;

use App\Http\Middleware\MaskOutgoingResponse;
use App\Services\IdMaskingService;
use App\Services\OsmGeocodingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\LogAktivitasAdmin;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\Kekeringan\FeedbackLaporan;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use Modules\Laporan\Models\Kekeringan\SurveiLapangan;
use Tests\TestCase;

class IdMaskingAndPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private string $desaId = '35.09.19.1004';
    private User $admin;
    private User $petugas;
    private User $warga;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Cache::flush();
        IdMaskingService::clearCache();

        DB::table('kecamatan')->insert([
            'id' => '35.09.19',
            'nama_kecamatan' => 'Kaliwates',
            'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('desa')->insert([
            'id' => $this->desaId,
            'id_kecamatan' => '35.09.19',
            'nama_desa' => 'Kaliwates',
            'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->admin = User::create([
            'id' => 'ADM2611000001',
            'nama_panjang' => 'Admin SIV',
            'email' => 'admin.siv@example.com',
            'password' => 'Password123',
            'nik' => '3509010000001001',
            'alamat' => 'Kantor BPBD',
            'no_hp' => '081200001001',
            'id_role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->petugas = User::create([
            'id' => 'PTG2611000001',
            'nama_panjang' => 'Petugas SIV',
            'email' => 'petugas.siv@example.com',
            'password' => 'Password123',
            'nik' => '3509010000001002',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081200001002',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $this->warga = User::create([
            'id' => 'WRG2611000001',
            'nama_panjang' => 'Warga SIV',
            'email' => 'warga.siv@example.com',
            'password' => 'Password123',
            'nik' => '3509010000001003',
            'alamat' => 'Dusun Krajan',
            'no_hp' => '081200001003',
            'id_role' => User::ROLE_WARGA,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);
    }

    public function test_id_masking_deterministik_siv_aman_dan_mendukung_rotasi_kunci(): void
    {
        $ids = [
            'KKR261000001',
            'KKR261000002',
            'DRP261000001',
            'GEO261000001',
            'SLK261100001',
            'SVG261100001',
            'TMA261100001',
            'FBK261100001',
            'ADM2611000001',
            'LOG20261104000001',
        ];

        foreach ($ids as $id) {
            $tokenA = IdMaskingService::mask($id);
            $tokenB = IdMaskingService::mask($id);

            $this->assertNotSame($id, $tokenA);
            $this->assertSame($tokenA, $tokenB, 'Masking harus deterministik untuk ID yang sama');
            $this->assertSame($id, IdMaskingService::unmask($tokenA));
            $this->assertSame($id, IdMaskingService::unmask($id), 'ID asli harus tetap kompatibel');
        }

        // Avalanche effect (anti-enumerasi): beda 1 digit -> token berbeda total
        $token1 = IdMaskingService::mask('KKR261000001');
        $token2 = IdMaskingService::mask('KKR261000002');
        $this->assertNotSame(substr($token1, 0, 12), substr($token2, 0, 12));

        // Anti-tampering: ubah 1 karakter pada token -> ditolak oleh MAC tag
        $tampered = substr($token1, 0, -1) . ($token1[-1] === 'A' ? 'B' : 'A');
        $this->assertSame($tampered, IdMaskingService::unmask($tampered));

        // Non-entity ID tidak ikut dienkripsi
        $this->assertSame('35.09.19.1004', IdMaskingService::mask('35.09.19.1004'));
        $this->assertSame('SP01', IdMaskingService::mask('SP01'));

        // Key rotation: rotasi ID_MASKING_KEY dengan kunci lama di ID_MASKING_PREVIOUS_KEYS
        $oldSecret = config('app.id_masking_key');
        config([
            'app.id_masking_key' => 'base64:RotatedNewKey32BytesForTestingOnly=',
            'app.id_masking_previous_keys' => [$oldSecret],
        ]);
        IdMaskingService::clearCache();

        $this->assertSame('KKR261000001', IdMaskingService::unmask($token1));
        $newToken = IdMaskingService::mask('KKR261000001');
        $this->assertNotSame($token1, $newToken);
        $this->assertSame('KKR261000001', IdMaskingService::unmask($newToken));
    }

    public function test_token_masking_konsisten_lintas_endpoint_peta_list_auth_dan_query_filter(): void
    {
        $petugas2 = User::create([
            'id' => 'PTG2610000099',
            'nama_panjang' => 'Petugas Kedua SIV',
            'email' => 'petugas2.siv@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000798',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081234567798',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $laporan = LaporanKekeringan::create([
            'id' => 'KKR261000010',
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $this->warga->nama_panjang,
            'kontak_pelapor' => $this->warga->no_hp,
            'deskripsi' => 'Sumur mengering uji lintas endpoint',
            'alamat_lokasi' => 'Kaliwates',
            'foto' => ['laporan/kekeringan/dummy-kkr-01.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7020, -8.1686), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);
        $laporan->timPetugas()->sync([
            $this->petugas->id => ['ditugaskan_oleh' => $this->admin->id],
            $petugas2->id => ['ditugaskan_oleh' => $this->admin->id],
        ]);

        FeedbackLaporan::create([
            'id' => 'FBK261100010',
            'id_laporan' => $laporan->id,
            'id_validator' => $this->admin->id,
            'tahap_feedback' => 'screening_awal',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Siap disurvei',
        ]);

        LogAktivitasAdmin::catat($this->admin->id, 'tugaskan_petugas', 'Assign', $this->petugas->id);

        $maskedLaporanId = IdMaskingService::mask($laporan->id);
        $maskedPetugasId = IdMaskingService::mask($this->petugas->id);
        $maskedPetugas2Id = IdMaskingService::mask($petugas2->id);
        $maskedAdminId = IdMaskingService::mask($this->admin->id);
        $maskedWargaId = IdMaskingService::mask($this->warga->id);

        // 1. Endpoint /me menghasilkan token user identik
        $meRes = $this->actingAs($this->petugas)->getJson('/api/v1/me')->assertOk();
        $this->assertSame($maskedPetugasId, $meRes->json('data.id'));

        // 2. Endpoint list laporan mengembalikan token konsisten untuk id, id_user, tim_petugas (tanpa pivot), dan status SQL
        $listRes = $this->actingAs($this->petugas)->getJson('/api/v1/laporan-kekeringan')->assertOk();
        $row = collect($listRes->json('data.data'))->firstWhere('id', $maskedLaporanId);
        $this->assertNotNull($row);
        $this->assertSame($maskedWargaId, $row['id_user']);
        $this->assertArrayNotHasKey('id_petugas', $row);
        $this->assertSame('diterima_awal', $row['status_laporan']);
        $this->assertSame('diterima_awal', $row['status_efektif']);
        $this->assertCount(2, $row['tim_petugas']);
        $this->assertArrayNotHasKey('pivot', $row['tim_petugas'][0]);
        $timIds = collect($row['tim_petugas'])->pluck('id')->all();
        $this->assertContains($maskedPetugasId, $timIds);
        $this->assertContains($maskedPetugas2Id, $timIds);
        // List memuat ringkasan feedbacks yang ramping (tanpa kolom teks panjang pesan_feedback maupun petugas_ids)
        $this->assertArrayHasKey('feedbacks', $row);
        $this->assertArrayNotHasKey('pesan_feedback', $row['feedbacks'][0]);
        $this->assertArrayNotHasKey('petugas_ids', $row['feedbacks'][0]);

        // 3. Endpoint Peta Spasial mengembalikan ID identik & tidak membocorkan header internal
        $petaRes = $this->getJson('/api/v1/peta/laporan-daerah')->assertOk();
        $this->assertFalse($petaRes->headers->has(MaskOutgoingResponse::ALREADY_MASKED_HEADER));
        $petaFeature = collect($petaRes->json('data.layers.kekeringan.features'))
            ->firstWhere('properties.id', $maskedLaporanId);
        $this->assertNotNull($petaFeature);

        // 4. Filter ?nomor_referensi= memakai token tersamar maupun ID asli/parsial
        $filteredList = $this->actingAs($this->admin)
            ->getJson("/api/v1/laporan-kekeringan?nomor_referensi={$maskedLaporanId}")
            ->assertOk();
        $this->assertCount(1, $filteredList->json('data.data'));
        $this->assertSame($maskedLaporanId, $filteredList->json('data.data.0.id'));

        $filteredPartial = $this->actingAs($this->admin)
            ->getJson('/api/v1/laporan-kekeringan?nomor_referensi=KKR26100001')
            ->assertOk();
        $this->assertSame($maskedLaporanId, $filteredPartial->json('data.data.0.id'));

        // 5. Filter log aktivitas memakai ?id_admin=<masked>&target_id_user=<masked> dan response masking terisi
        $logRes = $this->actingAs($this->admin)
            ->getJson("/api/v1/admin/log-aktivitas?id_admin={$maskedAdminId}&target_id_user={$maskedPetugasId}")
            ->assertOk();
        $this->assertCount(1, $logRes->json('data.data'));
        $this->assertSame($maskedAdminId, $logRes->json('data.data.0.id_admin'));
        $this->assertSame($maskedPetugasId, $logRes->json('data.data.0.target_id_user'));

        // 6. Tugaskan petugas via JSON body bertoken masked -> berhasil didekripsi sebelum FormRequest
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-kekeringan/{$maskedLaporanId}/tugaskan", [
                'petugas_ids' => [$maskedPetugasId, $maskedPetugas2Id],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.tim_petugas');

        // 7. Route model binding {user} dengan token hasil masking di /admin/users/{user}
        $this->actingAs($this->admin)
            ->getJson("/api/v1/admin/users/{$maskedPetugasId}")
            ->assertOk()
            ->assertJsonPath('data.id', $maskedPetugasId);

        // 8. Fallback raw JSON body tanpa Content-Type: application/json tetap terdekripsi
        $this->actingAs($this->admin)
            ->call(
                'POST',
                "/api/v1/laporan-kekeringan/{$maskedLaporanId}/tugaskan",
                [],
                [],
                [],
                ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'text/plain'],
                json_encode(['petugas_ids' => [$maskedPetugasId, $maskedPetugas2Id]], JSON_THROW_ON_ERROR)
            )
            ->assertOk()
            ->assertJsonCount(2, 'data.tim_petugas');

        // 9. Route skip list tetap berjalan normal tanpa kehilangan payload
        $this->getJson('/api/v1/peta/poligon-desa')->assertOk()->assertJsonPath('type', 'FeatureCollection');
        $this->getJson('/api/v1/status-pengaduan')->assertOk()->assertJsonPath('success', true);
    }

    public function test_accessor_status_laporan_mencatat_warning_jika_diakses_tanpa_eager_load(): void
    {
        $laporan = LaporanKekeringan::create([
            'id' => 'KKR261000011',
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'deskripsi' => 'Uji accessor guard',
            'alamat_lokasi' => 'Kaliwates',
            'foto' => ['laporan/kekeringan/dummy-kkr-01.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7020, -8.1686), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn (string $message) => str_contains($message, 'tanpa eager-load feedbacks'));

        $fresh = LaporanKekeringan::findOrFail($laporan->id);
        $this->assertSame('menunggu', $fresh->status_laporan);
    }

    public function test_reverse_geocode_mengisi_alamat_dari_key_alamat_lengkap(): void
    {
        $mock = $this->mock(OsmGeocodingService::class);
        $mock->shouldReceive('reverseGeocode')
            ->once()
            ->andReturn(['alamat_lengkap' => 'Jl. Kaliwates No. 99, Kabupaten Jember']);

        $res = $this->actingAs($this->admin)->postJson('/api/v1/admin/users', [
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'nik' => '3509019999991111',
            'email' => 'petugas.geoautofill@example.com',
            'nama_panjang' => 'Petugas Geo Autofill',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'no_hp' => '081299991111',
            'lokasi' => [
                'type' => 'Point',
                'coordinates' => [113.7000, -8.1700],
            ],
        ]);

        $res->assertStatus(201);
        $this->assertDatabaseHas('users', [
            'email' => 'petugas.geoautofill@example.com',
            'alamat' => 'Jl. Kaliwates No. 99, Kabupaten Jember',
        ]);
    }

    public function test_survei_geolistrik_menyimpan_koordinat_titik_mata_air_via_prepared_statement(): void
    {
        $laporan = \Modules\Laporan\Models\Geolistrik\LaporanGeolistrik::create([
            'id' => 'GEO261000099',
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'deskripsi' => 'Uji prepared binding titik mata air',
            'alamat_lokasi' => 'Kaliwates',
            'foto' => ['laporan/geolistrik/dummy-geo-01.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);
        $laporan->timPetugas()->attach($this->petugas->id);

        $maskedGeoId = IdMaskingService::mask($laporan->id);

        $res = $this->actingAs($this->petugas)->postJson("/api/v1/laporan-geolistrik/{$maskedGeoId}/survei", [
            'tanggal_survei' => '2026-11-29',
            'catatan_hasil' => 'Akuifer terdeteksi 50m',
            'titik_mata_air' => [
                [
                    'coordinates' => [113.7123, -8.1654],
                    'keterangan' => 'Titik prepared statement',
                ],
            ],
        ]);

        $res->assertStatus(201);
        $coords = DB::selectOne('SELECT ST_X(lokasi) AS lng, ST_Y(lokasi) AS lat FROM titik_mata_air WHERE keterangan = ?', [
            'Titik prepared statement',
        ]);

        $this->assertNotNull($coords);
        $this->assertEqualsWithDelta(113.7123, (float) $coords->lng, 0.0001);
        $this->assertEqualsWithDelta(-8.1654, (float) $coords->lat, 0.0001);
    }

    public function test_response_laporan_dan_peta_memisahkan_id_masked_dan_nomor_tiket_asli(): void
    {
        $rawId = 'KKR261000088';
        LaporanKekeringan::create([
            'id' => $rawId,
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'deskripsi' => 'Uji pemisahan id masked dan nomor_tiket',
            'alamat_lokasi' => 'Kaliwates',
            'foto' => ['laporan/kekeringan/dummy-kkr-01.webp'],
            'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(113.7020, -8.1686), 4326)'),
            'tanggal_pelaporan' => now(),
        ]);

        $maskedId = IdMaskingService::mask($rawId);

        $listRes = $this->actingAs($this->warga)->getJson('/api/v1/laporan-kekeringan?nomor_tiket=' . $rawId);
        $listRes->assertStatus(200)
            ->assertJsonPath('data.data.0.id', $maskedId)
            ->assertJsonPath('data.data.0.nomor_tiket', $rawId);

        $detailRes = $this->actingAs($this->warga)->getJson("/api/v1/laporan-kekeringan/{$maskedId}");
        $detailRes->assertStatus(200)
            ->assertJsonPath('data.id', $maskedId)
            ->assertJsonPath('data.nomor_tiket', $rawId);

        $petaRes = $this->getJson('/api/v1/peta/sebaran-kekeringan');
        $petaRes->assertStatus(200)
            ->assertJsonPath('features.0.properties.id', $maskedId)
            ->assertJsonPath('features.0.properties.nomor_tiket', $rawId);
    }
}
