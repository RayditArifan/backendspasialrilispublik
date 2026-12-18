<?php

namespace Tests\Feature;

use App\Services\IdMaskingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use Modules\Laporan\Models\Kekeringan\SurveiLapangan;
use Tests\TestCase;

class LaporanKekeringanTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private User $petugas;
    private User $warga;
    private string $desaId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        // Pastikan fungsi aggregate max(uuid) tersedia di database pengujian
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

        // Buat wilayah dummy Jember (kode PUM Kaliwates / Kelurahan Kaliwates)
        DB::table('kecamatan')->insert([
            'id' => '35.09.19',
            'nama_kecamatan' => 'Kaliwates',
            'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->desaId = '35.09.19.1004';
        DB::table('desa')->insert([
            'id' => $this->desaId,
            'id_kecamatan' => '35.09.19',
            'nama_desa' => 'Kaliwates',
            'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6  -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Buat Akun Uji
        $this->admin = User::create([
            'id' => 'ADM-KKR-001',
            'nama_panjang' => 'Admin BPBD Uji',
            'email' => 'admin.bpbd@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000091',
            'alamat' => 'Kantor BPBD Jember',
            'no_hp' => '081234567891',
            'id_role' => User::ROLE_ADMIN,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $this->petugas = User::create([
            'id' => 'PTG-KKR-001',
            'nama_panjang' => 'Petugas Lapangan Uji',
            'email' => 'petugas.lapangan@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000092',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081234567892',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $this->warga = User::create([
            'id' => 'WRG-KKR-001',
            'nama_panjang' => 'Warga Pelapor Uji',
            'email' => 'warga.pelapor@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000093',
            'alamat' => 'Dusun Krajan RT 01',
            'no_hp' => '081234567893',
            'id_role' => User::ROLE_WARGA,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);
    }

    public function test_tamu_dapat_membuat_laporan_kekeringan_dengan_nama_dan_kontak(): void
    {
        $foto = UploadedFile::fake()->image('kondisi_kekeringan.jpg', 600, 400);

        $payload = [
            'nama_pelapor' => 'Warga Tamu',
            'kontak_pelapor' => '085299998888',
            'deskripsi' => 'Air sumur mengering sejak seminggu lalu.',
            'alamat_lokasi' => 'Jl. Mawar No. 12',
            'id_desa' => $this->desaId,
            'lokasi' => [
                'type' => 'Point',
                'coordinates' => [113.7000, -8.1700],
            ],
            'foto' => [$foto],
        ];

        $response = $this->postJson('/api/v1/laporan-kekeringan', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nama_pelapor', 'Warga Tamu');

        $this->assertDatabaseHas('laporan_kekeringan', [
            'nama_pelapor' => 'Warga Tamu',
            'kontak_pelapor' => '085299998888',
            'id_desa' => $this->desaId,
        ]);
    }

    public function test_upload_foto_diatas_100kb_ditolak(): void
    {
        // Buat file fake berukuran 150 KB (> 100 KB)
        $fotoBesar = UploadedFile::fake()->create('foto_terlalu_besar.jpg', 150, 'image/jpeg');

        $payload = [
            'nama_pelapor'   => 'Warga Tamu',
            'kontak_pelapor' => '085299998888',
            'deskripsi'      => 'Air sumur mengering.',
            'alamat_lokasi'  => 'Jl. Mawar No. 12',
            'id_desa'        => $this->desaId,
            'lokasi'         => [
                'type'        => 'Point',
                'coordinates' => [113.7000, -8.1700],
            ],
            'foto'           => [$fotoBesar],
        ];

        $response = $this->postJson('/api/v1/laporan-kekeringan', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['foto.0']);
    }

    public function test_warga_terautentikasi_dapat_membuat_laporan_kekeringan(): void
    {
        $foto = UploadedFile::fake()->image('warga_laporan.jpg', 600, 400);

        $payload = [
            'deskripsi' => 'Kekeringan di area persawahan dan sumur warga.',
            'alamat_lokasi' => 'Dusun Krajan',
            'id_desa' => $this->desaId,
            'lokasi' => [
                'type' => 'Point',
                'coordinates' => [113.7000, -8.1700],
            ],
            'foto' => [$foto],
        ];

        $response = $this->actingAs($this->warga)
            ->postJson('/api/v1/laporan-kekeringan', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id_user', $this->warga->id)
            ->assertJsonPath('data.nama_pelapor', $this->warga->nama_panjang);

        $this->assertDatabaseHas('laporan_kekeringan', [
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
        ]);
    }

    public function test_warga_hanya_melihat_laporan_miliknya_sendiri(): void
    {
        $laporanSendiri = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $this->warga->nama_panjang,
            'kontak_pelapor' => $this->warga->no_hp,
            'deskripsi' => 'Laporan milik warga sendiri',
            'alamat_lokasi' => 'Dusun Krajan RT 01',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);

        $userLain = User::create([
            'id' => 'WRG-KKR-002',
            'nama_panjang' => 'Warga Lain',
            'email' => 'warga.lain@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000094',
            'alamat' => 'Alamat Lain',
            'no_hp' => '081299990094',
            'id_role' => User::ROLE_WARGA,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $laporanUserLain = LaporanKekeringan::create([
            'id_user' => $userLain->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $userLain->nama_panjang,
            'kontak_pelapor' => $userLain->no_hp,
            'deskripsi' => 'Laporan milik warga lain',
            'alamat_lokasi' => 'Dusun Krajan RT 02',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);

        $response = $this->actingAs($this->warga)
            ->getJson('/api/v1/laporan-kekeringan');

        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();

        $this->assertContains(IdMaskingService::mask($laporanSendiri->id), $ids);
        $this->assertNotContains(IdMaskingService::mask($laporanUserLain->id), $ids);
    }

    public function test_admin_dapat_melihat_seluruh_laporan_dan_detail_lengkap(): void
    {
        $laporan = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $this->warga->nama_panjang,
            'kontak_pelapor' => $this->warga->no_hp,
            'deskripsi' => 'Laporan uji detail admin',
            'alamat_lokasi' => 'Dusun Krajan RT 01',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);

        $responseDaftar = $this->actingAs($this->admin)
            ->getJson('/api/v1/laporan-kekeringan');

        $maskedLaporanId = IdMaskingService::mask($laporan->id);

        $responseDaftar->assertOk();
        $ids = collect($responseDaftar->json('data.data'))->pluck('id')->all();
        $this->assertContains($maskedLaporanId, $ids);

        $responseDetail = $this->actingAs($this->admin)
            ->getJson("/api/v1/laporan-kekeringan/{$maskedLaporanId}");

        $responseDetail->assertOk()
            ->assertJsonPath('data.id', $maskedLaporanId)
            ->assertJsonPath('data.deskripsi', 'Laporan uji detail admin');
    }

    public function test_admin_dapat_memberikan_feedback_diterima_pada_laporan_kekeringan(): void
    {
        $laporan = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $this->warga->nama_panjang,
            'kontak_pelapor' => $this->warga->no_hp,
            'deskripsi' => 'Kekeringan butuh asesmen',
            'alamat_lokasi' => 'Dusun Krajan RT 01',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);

        $dummyPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $lampiran = UploadedFile::fake()->createWithContent('disposisi_survei.pdf', $dummyPdf);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Laporan diterima dan diteruskan ke tim asesmen lapangan.',
                'lampiran' => [$lampiran],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.jenis_feedback', 'diterima');

        $this->assertDatabaseHas('feedback_laporan', [
            'id_laporan' => $laporan->id,
            'id_validator' => $this->admin->id,
            'tahap_feedback' => 'screening_awal',
            'jenis_feedback' => 'diterima',
        ]);
    }

    public function test_warga_dilarang_memberikan_feedback_laporan(): void
    {
        $laporan = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $this->warga->nama_panjang,
            'kontak_pelapor' => $this->warga->no_hp,
            'deskripsi' => 'Coba feedback oleh warga',
            'alamat_lokasi' => 'Dusun Krajan RT 01',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);

        $response = $this->actingAs($this->warga)
            ->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Mencoba feedback',
            ]);

        $response->assertStatus(403);
    }

    public function test_laporan_kekeringan_memiliki_nomor_referensi_dan_dapat_diakses_via_nomor_referensi(): void
    {
        $payload = [
            'nama_pelapor' => 'Warga Referensi Test',
            'kontak_pelapor' => '081234567899',
            'deskripsi' => 'Pengujian nomor referensi singkat.',
            'alamat_lokasi' => 'Jl. Referensi No. 1',
            'id_desa' => $this->desaId,
            'lokasi' => [
                'type' => 'Point',
                'coordinates' => [113.7000, -8.1700],
            ],
            'foto' => [UploadedFile::fake()->image('referensi.jpg', 600, 400)],
        ];

        $createResponse = $this->postJson('/api/v1/laporan-kekeringan', $payload);
        $createResponse->assertStatus(201);

        $maskedId = $createResponse->json('data.id');
        $id = IdMaskingService::unmask($maskedId);

        $this->assertNotEmpty($maskedId);
        $this->assertNotSame($id, $maskedId);
        $this->assertMatchesRegularExpression('/^KKR\d{9}$/', $id);
        $this->assertSame(12, strlen($id));

        // Detail via template ID (token mask)
        $detailResponse = $this->actingAs($this->admin)
            ->getJson("/api/v1/laporan-kekeringan/{$maskedId}");
        $detailResponse->assertOk()
            ->assertJsonPath('data.id', $maskedId);

        // Filter daftar via nomor referensi tersamar
        $listResponse = $this->actingAs($this->admin)->getJson("/api/v1/laporan-kekeringan?nomor_referensi={$maskedId}");
        $listResponse->assertOk();
        $this->assertCount(1, $listResponse->json('data.data'));
        $this->assertEquals($maskedId, $listResponse->json('data.data.0.id'));
    }

    public function test_petugas_tidak_bisa_survei_tanpa_screening_awal(): void
    {
        $laporan = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $this->warga->nama_panjang,
            'kontak_pelapor' => $this->warga->no_hp,
            'deskripsi' => 'Laporan belum disetujui admin',
            'alamat_lokasi' => 'Dusun Krajan RT 01',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);
        $laporan->timPetugas()->attach($this->petugas->id);

        $dummyPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $dokumentasi = UploadedFile::fake()->createWithContent('survei.pdf', $dummyPdf);

        $response = $this->actingAs($this->petugas)->post('/api/v1/survei-lapangan', [
            'id_laporan' => $laporan->id,
            'tanggal_survei' => now()->toDateString(),
            'kondisi_kekeringan' => 'Kritis',
            'hasil_survei' => 'Debit sumur mengering total.',
            'dokumentasi' => $dokumentasi,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Survei lapangan hanya dapat dilakukan setelah laporan lolos validasi awal admin.');
    }

    public function test_petugas_bisa_survei_setelah_screening_awal_diterima(): void
    {
        $laporan = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $this->warga->nama_panjang,
            'kontak_pelapor' => $this->warga->no_hp,
            'deskripsi' => 'Laporan siap disurvei',
            'alamat_lokasi' => 'Dusun Krajan RT 02',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);
        $laporan->timPetugas()->attach($this->petugas->id);

        // Admin melakukan screening awal: diterima
        $this->actingAs($this->admin)->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
            'tahap_feedback' => 'screening_awal',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Screening awal lolos, silakan survei.',
        ])->assertStatus(201);

        $this->assertSame('diterima_awal', $laporan->fresh()->status_laporan);

        // Petugas melakukan survei lapangan
        $dummyPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $dokumentasi = UploadedFile::fake()->createWithContent('survei.pdf', $dummyPdf);

        $response = $this->actingAs($this->petugas)->post('/api/v1/survei-lapangan', [
            'id_laporan' => $laporan->id,
            'tanggal_survei' => now()->toDateString(),
            'kondisi_kekeringan' => 'Sedang',
            'hasil_survei' => 'Sumber air berjarak 1.5 km.',
            'dokumentasi' => $dokumentasi,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertSame('dalam_survei', $laporan->fresh()->status_laporan);
    }

    public function test_admin_tidak_bisa_keputusan_akhir_tanpa_survei(): void
    {
        $laporan = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $this->warga->nama_panjang,
            'kontak_pelapor' => $this->warga->no_hp,
            'deskripsi' => 'Coba langsung keputusan akhir',
            'alamat_lokasi' => 'Dusun Krajan RT 03',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);

        // Admin mencoba langsung keputusan akhir tanpa survei
        $response = $this->actingAs($this->admin)->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
            'tahap_feedback' => 'keputusan_akhir',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Langsung terima tanpa survei.',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['tahap_feedback']);
    }

    public function test_alur_penuh_validasi_awal_sampai_keputusan_akhir(): void
    {
        // 1. Warga membuat laporan
        $laporan = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $this->warga->nama_panjang,
            'kontak_pelapor' => $this->warga->no_hp,
            'deskripsi' => 'Alur lengkap e2e validasi',
            'alamat_lokasi' => 'Dusun Krajan RT 04',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);
        $laporan->timPetugas()->attach($this->petugas->id);

        $this->assertSame('menunggu', $laporan->status_laporan);

        // 2. Admin validasi awal (screening_awal: diterima)
        $this->actingAs($this->admin)->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
            'tahap_feedback' => 'screening_awal',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Screening awal diterima.',
        ])->assertStatus(201);

        $this->assertSame('diterima_awal', $laporan->fresh()->status_laporan);

        // 3. Petugas input survei
        $dummyPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $dokumentasi = UploadedFile::fake()->createWithContent('survei_e2e.pdf', $dummyPdf);

        $this->actingAs($this->petugas)->post('/api/v1/survei-lapangan', [
            'id_laporan' => $laporan->id,
            'tanggal_survei' => now()->toDateString(),
            'kondisi_kekeringan' => 'Kritis',
            'hasil_survei' => 'Perlu droping air segera.',
            'dokumentasi' => $dokumentasi,
        ])->assertStatus(201);

        $this->assertSame('dalam_survei', $laporan->fresh()->status_laporan);

        // 4. Admin keputusan akhir (keputusan_akhir: diterima)
        $this->actingAs($this->admin)->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
            'tahap_feedback' => 'keputusan_akhir',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Droping air dijadwalkan besok pagi.',
        ])->assertStatus(201);

        $this->assertSame('diterima', $laporan->fresh()->status_laporan);
    }

    public function test_backward_compatibility_status_efektif_dan_status_laporan(): void
    {
        $laporan = LaporanKekeringan::create([
            'id_user' => $this->warga->id,
            'id_desa' => $this->desaId,
            'nama_pelapor' => $this->warga->nama_panjang,
            'kontak_pelapor' => $this->warga->no_hp,
            'deskripsi' => 'Pengujian backward compatibility status_efektif',
            'alamat_lokasi' => 'Dusun Krajan RT 05',
            'foto' => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi' => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);

        // Saat baru dibuat: status_laporan == status_efektif == menunggu
        $this->assertSame('menunggu', $laporan->status_laporan);
        $this->assertSame('menunggu', $laporan->status_efektif);

        // Respon API harus menyertakan kedua field
        $response = $this->actingAs($this->admin)->getJson("/api/v1/laporan-kekeringan/{$laporan->id}");
        $response->assertOk()
            ->assertJsonPath('data.status_laporan', 'menunggu')
            ->assertJsonPath('data.status_efektif', 'menunggu');

        // Setelah screening awal diterima: kedua field harus sama-sama 'diterima_awal'
        $this->actingAs($this->admin)->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
            'tahap_feedback' => 'screening_awal',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Screening diterima.',
        ])->assertStatus(201);

        $responseAfterScreening = $this->actingAs($this->admin)->getJson("/api/v1/laporan-kekeringan/{$laporan->id}");
        $responseAfterScreening->assertOk()
            ->assertJsonPath('data.status_laporan', 'diterima_awal')
            ->assertJsonPath('data.status_efektif', 'diterima_awal');
    }

    public function test_daftar_laporan_urut_berdasarkan_jam_created_at_dan_mendukung_filter_tahun(): void
    {
        $lap2025 = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'nama_pelapor'      => $this->warga->nama_panjang,
            'kontak_pelapor'    => $this->warga->no_hp,
            'deskripsi'         => 'Laporan arsip 2025',
            'alamat_lokasi'     => 'Dusun Krajan 2025',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => '2025-11-10',
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);
        $lap2025->forceFill(['created_at' => Carbon::create(2025, 11, 10, 10, 0, 0, 'Asia/Jakarta')->utc()])->save();

        $lap2026Pagi = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'nama_pelapor'      => $this->warga->nama_panjang,
            'kontak_pelapor'    => $this->warga->no_hp,
            'deskripsi'         => 'Laporan 2026 pagi',
            'alamat_lokasi'     => 'Dusun Krajan Pagi',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => '2026-11-28',
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);
        $lap2026Pagi->forceFill(['created_at' => Carbon::create(2026, 11, 28, 8, 15, 0, 'Asia/Jakarta')->utc()])->save();

        $lap2026Sore = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'nama_pelapor'      => $this->warga->nama_panjang,
            'kontak_pelaporan'    => $this->warga->no_hp,
            'deskripsi'         => 'Laporan 2026 sore',
            'alamat_lokasi'     => 'Dusun Krajan Sore',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => '2026-11-28',
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);
        $lap2026Sore->forceFill(['created_at' => Carbon::create(2026, 11, 28, 16, 40, 0, 'Asia/Jakarta')->utc()])->save();

        $res2026 = $this->actingAs($this->warga)
            ->getJson('/api/v1/laporan-kekeringan?tahun=2026&per_page=100');
        $res2026->assertOk();

        $ids2026 = collect($res2026->json('data.data'))->pluck('id')->values();
        $this->assertFalse($ids2026->contains(IdMaskingService::mask($lap2025->id)));

        $idxSore = $ids2026->search(IdMaskingService::mask($lap2026Sore->id));
        $idxPagi = $ids2026->search(IdMaskingService::mask($lap2026Pagi->id));
        $this->assertIsInt($idxSore);
        $this->assertIsInt($idxPagi);
        $this->assertLessThan($idxPagi, $idxSore);

        $res2025 = $this->actingAs($this->warga)
            ->getJson('/api/v1/laporan-kekeringan?tahun=2025&per_page=100');
        $res2025->assertOk();
        $ids2025 = collect($res2025->json('data.data'))->pluck('id')->values();
        $this->assertTrue($ids2025->contains(IdMaskingService::mask($lap2025->id)));
        $this->assertFalse($ids2025->contains(IdMaskingService::mask($lap2026Pagi->id)));

        $this->actingAs($this->warga)
            ->getJson('/api/v1/laporan-kekeringan?tahun=bukan-angka')
            ->assertStatus(422);
    }

    public function test_validasi_dan_alur_multi_petugas_via_petugas_ids_tanpa_batas_atas(): void
    {
        $petugasList = [$this->petugas];
        for ($i = 2; $i <= 6; $i++) {
            $petugasList[] = User::create([
                'id'           => "PTG-MLT-00{$i}",
                'nama_panjang' => "Petugas Multi {$i}",
                'email'        => "petugas.multi{$i}@example.com",
                'password'     => 'Password123',
                'nik'          => "350901000000070{$i}",
                'alamat'       => 'Posko BPBD',
                'no_hp'        => "08123456770{$i}",
                'id_role'      => User::ROLE_PETUGAS,
                'id_desa'      => $this->desaId,
                'is_active'    => true,
            ]);
        }

        $petugasNonTugas = User::create([
            'id'           => 'PTG-OTHER-99',
            'nama_panjang' => 'Petugas Non Tugas',
            'email'        => 'petugas.other99@example.com',
            'password'     => 'Password123',
            'nik'          => '3509010000000799',
            'alamat'       => 'Posko Lain',
            'no_hp'        => '081234567799',
            'id_role'      => User::ROLE_PETUGAS,
            'id_desa'      => $this->desaId,
            'is_active'    => true,
        ]);

        $laporan = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'nama_pelapor'      => $this->warga->nama_panjang,
            'kontak_pelapor'    => $this->warga->no_hp,
            'deskripsi'         => 'Uji penugasan tim multi petugas',
            'alamat_lokasi'     => 'Dusun Krajan RT 10',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);

        // 1. Jika key petugas_ids dikirim kosong [] atau kurang dari 2, ditolak 422 berbahasa Indonesia
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
                'tahap_feedback' => 'screening_awal',
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Coba tanpa pilih cukup petugas.',
                'petugas_ids'    => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['petugas_ids'])
            ->assertJsonPath('errors.petugas_ids.0', 'Pilih minimal 2 petugas untuk laporan yang disetujui.');

        // 2. Mengirim ID user non-petugas (warga) harus ditolak 422
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
                'tahap_feedback' => 'screening_awal',
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Coba campur role warga.',
                'petugas_ids'    => [IdMaskingService::mask($this->petugas->id), IdMaskingService::mask($this->warga->id)],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['petugas_ids.1']);

        // 3. Mengirim 6 petugas sekaligus (tanpa batas maksimal) dengan token masking berhasil dan tersimpan di tabel pivot
        $maskedIds = array_map(fn (User $u) => IdMaskingService::mask($u->id), $petugasList);
        $approveRes = $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
                'tahap_feedback' => 'screening_awal',
                'jenis_feedback' => 'diterima',
                'pesan_feedback' => 'Tim gabungan 6 petugas ditugaskan.',
                'petugas_ids'    => $maskedIds,
            ]);

        $approveRes->assertStatus(201);
        $this->assertArrayNotHasKey('petugas_ids', $approveRes->json('data'));
        $this->assertDatabaseCount('laporan_kekeringan_petugas', 6);

        // 4. Petugas anggota ke-6 dapat melihat laporan & tim_petugas (tanpa pivot), mengirim survei (201), dan rekan tim ke-2 ditolak 422 (1 laporan = 1 survei)
        $maskedLaporanId = IdMaskingService::mask($laporan->id);
        $member6 = $petugasList[5];
        $memberList = $this->actingAs($member6)->getJson('/api/v1/laporan-kekeringan')->assertOk();
        $rowMember = collect($memberList->json('data.data'))->firstWhere('id', $maskedLaporanId);
        $this->assertNotNull($rowMember);
        $this->assertCount(6, $rowMember['tim_petugas']);
        $this->assertArrayNotHasKey('pivot', $rowMember['tim_petugas'][0]);
        $this->assertSame($maskedIds[0], $rowMember['tim_petugas'][0]['id']);

        $dummyPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $this->actingAs($petugasNonTugas)->post('/api/v1/survei-lapangan', [
            'id_laporan'         => $maskedLaporanId,
            'tanggal_survei'     => now()->toDateString(),
            'kondisi_kekeringan' => 'Berat',
            'hasil_survei'       => 'Petugas luar mencoba survei.',
            'dokumentasi'        => UploadedFile::fake()->createWithContent('other.pdf', $dummyPdf),
        ])->assertStatus(403);

        $this->actingAs($member6)->post('/api/v1/survei-lapangan', [
            'id_laporan'         => $maskedLaporanId,
            'tanggal_survei'     => now()->toDateString(),
            'kondisi_kekeringan' => 'Kritis',
            'hasil_survei'       => 'Survei oleh petugas anggota tim ke-6.',
            'dokumentasi'        => UploadedFile::fake()->createWithContent('member6.pdf', $dummyPdf),
        ])->assertStatus(201);

        // Submit survei kedua oleh rekan tim lain pada laporan yang sama wajib ditolak 422
        $this->actingAs($petugasList[1])->post('/api/v1/survei-lapangan', [
            'id_laporan'         => $maskedLaporanId,
            'tanggal_survei'     => now()->toDateString(),
            'kondisi_kekeringan' => 'Kritis',
            'hasil_survei'       => 'Percobaan submit survei ganda oleh anggota ke-2.',
            'dokumentasi'        => UploadedFile::fake()->createWithContent('member2.pdf', $dummyPdf),
        ])->assertStatus(422)->assertJsonValidationErrors(['id_laporan']);

        // 5. Endpoint /tugaskan mewajibkan minimal 2 petugas dan mengganti (sync) daftar tim sebelumnya
        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-kekeringan/{$maskedLaporanId}/tugaskan", [
                'petugas_ids' => [$maskedIds[0]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['petugas_ids']);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/laporan-kekeringan/{$maskedLaporanId}/tugaskan", [
                'petugas_ids' => [$maskedIds[1], $maskedIds[2]],
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.tim_petugas');

        // Member ke-6 yang sudah tidak masuk tim baru tidak lagi melihat laporan di daftarnya
        $removedMemberList = $this->actingAs($member6)->getJson('/api/v1/laporan-kekeringan')->assertOk();
        $this->assertNull(collect($removedMemberList->json('data.data'))->firstWhere('id', $maskedLaporanId));

        // 6. Setelah admin mengirim keputusan_akhir tanpa petugas_ids, laporan tetap terlihat oleh tim petugas aktif di daftar
        $this->actingAs($this->admin)->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
            'tahap_feedback' => 'keputusan_akhir',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Selesai disetujui.',
        ])->assertStatus(201);

        $afterFinalList = $this->actingAs($petugasList[1])->getJson('/api/v1/laporan-kekeringan')->assertOk();
        $this->assertContains($maskedLaporanId, collect($afterFinalList->json('data.data'))->pluck('id')->all());
    }

    public function test_warga_tetap_dapat_melihat_laporan_dan_survei_selesai_tanpa_kebocoran_kontak_dan_surat_tugas(): void
    {
        $wargaIseng = User::create([
            'id'           => 'WRG-ISENG-01',
            'nama_panjang' => 'Warga Iseng',
            'email'        => 'warga.iseng@example.com',
            'password'     => 'Password123',
            'nik'          => '3509010000000888',
            'alamat'       => 'Dusun Uji',
            'no_hp'        => '081234567888',
            'id_role'      => User::ROLE_WARGA,
            'id_desa'      => $this->desaId,
            'is_active'    => true,
        ]);

        $laporanBelumSelesai = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'nama_pelapor'      => 'Pelapor Asli',
            'kontak_pelapor'    => '081299991234',
            'deskripsi'         => 'Laporan masih diproses survei',
            'alamat_lokasi'     => 'Dusun Proses',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)"),
        ]);
        $laporanBelumSelesai->timPetugas()->attach($this->petugas->id);

        $dummyPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";
        $this->actingAs($this->admin)->postJson("/api/v1/laporan-kekeringan/{$laporanBelumSelesai->id}/feedback", [
            'tahap_feedback' => 'screening_awal',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Lolos screening awal.',
            'lampiran'       => [UploadedFile::fake()->createWithContent('surat_tugas_rahasia.pdf', $dummyPdf)],
        ])->assertStatus(201);

        $this->actingAs($this->petugas)->post('/api/v1/survei-lapangan', [
            'id_laporan'         => $laporanBelumSelesai->id,
            'tanggal_survei'     => now()->toDateString(),
            'kondisi_kekeringan' => 'Berat',
            'hasil_survei'       => 'Survei sedang berlangsung.',
            'dokumentasi'        => UploadedFile::fake()->createWithContent('survei_proses.pdf', $dummyPdf),
        ])->assertStatus(201);

        $surveiProses = SurveiLapangan::where('id_laporan', $laporanBelumSelesai->id)->firstOrFail();

        // Laporan yang sudah selesai keputusan akhir
        $laporanSelesai = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'nama_pelapor'      => 'Pelapor Selesai',
            'kontak_pelapor'    => '081299995678',
            'deskripsi'         => 'Laporan sudah selesai disetujui',
            'alamat_lokasi'     => 'Dusun Selesai',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7010, -8.1710), 4326)"),
        ]);
        $laporanSelesai->timPetugas()->attach($this->petugas->id);

        $this->actingAs($this->admin)->postJson("/api/v1/laporan-kekeringan/{$laporanSelesai->id}/feedback", [
            'tahap_feedback' => 'screening_awal',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Lolos screening awal.',
        ])->assertStatus(201);

        $this->actingAs($this->petugas)->post('/api/v1/survei-lapangan', [
            'id_laporan'         => $laporanSelesai->id,
            'tanggal_survei'     => now()->toDateString(),
            'kondisi_kekeringan' => 'Kritis',
            'hasil_survei'       => 'Survei selesai dan disetujui.',
            'dokumentasi'        => UploadedFile::fake()->createWithContent('survei_selesai.pdf', $dummyPdf),
        ])->assertStatus(201);

        $surveiSelesai = SurveiLapangan::where('id_laporan', $laporanSelesai->id)->firstOrFail();

        $this->actingAs($this->admin)->postJson("/api/v1/laporan-kekeringan/{$laporanSelesai->id}/feedback", [
            'tahap_feedback' => 'keputusan_akhir',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Disetujui akhir.',
        ])->assertStatus(201);

        // 1. Warga lain membuka detail laporan orang lain: deskripsi & status terbaca, tetapi kontak & lampiran tidak bocor
        $detailRes = $this->actingAs($wargaIseng)
            ->getJson('/api/v1/laporan-kekeringan/' . IdMaskingService::mask($laporanBelumSelesai->id))
            ->assertOk();

        $detailData = $detailRes->json('data');
        $this->assertSame('Laporan masih diproses survei', $detailData['deskripsi']);
        $this->assertArrayNotHasKey('kontak_pelapor', $detailData);
        $this->assertArrayNotHasKey('email', $detailData['pelapor']);
        $this->assertArrayNotHasKey('no_hp', $detailData['pelapor']);
        $this->assertNotEmpty($detailData['tim_petugas']);
        $this->assertArrayNotHasKey('email', $detailData['tim_petugas'][0]);
        $this->assertArrayNotHasKey('no_hp', $detailData['tim_petugas'][0]);
        $this->assertArrayNotHasKey('pivot', $detailData['tim_petugas'][0]);
        $this->assertArrayNotHasKey('lampiran', $detailData['feedbacks'][0]);
        $this->assertArrayNotHasKey('petugas_ids', $detailData['feedbacks'][0]);

        // 2. Warga memanggil daftar survei: hanya survei laporan selesai (diterima) yang tampil & tanpa email/no_hp petugas
        $surveiListRes = $this->actingAs($wargaIseng)->getJson('/api/v1/survei-lapangan?per_page=100')->assertOk();
        $surveiItems = collect($surveiListRes->json('data.data'));
        $maskedSelesaiId = IdMaskingService::mask($surveiSelesai->id);
        $maskedProsesId = IdMaskingService::mask($surveiProses->id);

        $rowSelesai = $surveiItems->firstWhere('id', $maskedSelesaiId);
        $this->assertNotNull($rowSelesai);
        $this->assertArrayNotHasKey('email', $rowSelesai['petugas']);
        $this->assertArrayNotHasKey('no_hp', $rowSelesai['petugas']);
        $this->assertNull($surveiItems->firstWhere('id', $maskedProsesId));

        // 3. Warga membuka detail survei belum selesai -> 404; survei sudah selesai -> 200 tanpa kontak petugas
        $this->actingAs($wargaIseng)->getJson("/api/v1/survei-lapangan/{$maskedProsesId}")->assertStatus(404);

        $detailSurveiSelesai = $this->actingAs($wargaIseng)
            ->getJson("/api/v1/survei-lapangan/{$maskedSelesaiId}")
            ->assertOk()
            ->json('data');
        $this->assertArrayNotHasKey('email', $detailSurveiSelesai['petugas']);
        $this->assertArrayNotHasKey('no_hp', $detailSurveiSelesai['petugas']);
    }

    public function test_daftar_dan_detail_survei_lapangan_tidak_memicu_lazy_load_warning(): void
    {
        $laporan = LaporanKekeringan::create([
            'id_user'           => $this->warga->id,
            'id_desa'           => $this->desaId,
            'nama_pelapor'      => 'Pelapor Uji Status Survei',
            'kontak_pelapor'    => '081234560000',
            'deskripsi'         => 'Uji komputasi status_laporan langsung di SQL',
            'alamat_lokasi'     => 'Dusun Uji SQL',
            'foto'              => ['laporan/kekeringan/dummy-kkr.webp'],
            'tanggal_pelaporan' => now(),
            'lokasi'            => DB::raw("ST_SetSRID(ST_MakePoint(113.7020, -8.1720), 4326)"),
        ]);
        $laporan->timPetugas()->attach($this->petugas->id);

        $this->actingAs($this->admin)->postJson("/api/v1/laporan-kekeringan/{$laporan->id}/feedback", [
            'tahap_feedback' => 'screening_awal',
            'jenis_feedback' => 'diterima',
            'pesan_feedback' => 'Lolos screening awal.',
        ])->assertStatus(201);

        Storage::fake('public');
        $dummyPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";

        $this->actingAs($this->petugas)->post('/api/v1/survei-lapangan', [
            'id_laporan'         => $laporan->id,
            'tanggal_survei'     => now()->toDateString(),
            'kondisi_kekeringan' => 'Kritis',
            'hasil_survei'       => 'Sumber air menyusut.',
            'rekomendasi'        => 'Droping air berkala.',
            'dokumentasi'        => UploadedFile::fake()->createWithContent('survei_uji.pdf', $dummyPdf),
        ])->assertStatus(201);

        $survei = SurveiLapangan::where('id_laporan', $laporan->id)->firstOrFail();

        Log::spy();

        $maskedSurveiId = IdMaskingService::mask($survei->id);
        $listResponse = $this->actingAs($this->admin)
            ->getJson('/api/v1/survei-lapangan?per_page=100')
            ->assertOk();

        $listRow = collect($listResponse->json('data.data'))->firstWhere('id', $maskedSurveiId);
        $this->assertNotNull($listRow);
        $this->assertSame('dalam_survei', $listRow['laporan']['status_laporan']);

        $detailResponse = $this->actingAs($this->admin)
            ->getJson("/api/v1/survei-lapangan/{$maskedSurveiId}")
            ->assertOk();

        $this->assertSame('dalam_survei', $detailResponse->json('data.laporan.status_laporan'));

        Log::shouldNotHaveReceived('warning');
    }

    public function test_pengiriman_laporan_kekeringan_tanpa_foto_dan_foto_url_ditolak_422(): void
    {
        $guestPayload = [
            'nama_pelapor'   => 'Tamu Tanpa Foto',
            'kontak_pelapor' => '081234567890',
            'deskripsi'      => 'Air sumur mengering tetapi tidak melampirkan foto.',
            'id_desa'        => $this->desaId,
            'foto_url'       => [],
        ];

        $this->postJson('/api/v1/laporan-kekeringan', $guestPayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['foto', 'foto_url']);

        $wargaPayload = [
            'deskripsi' => 'Warga mengirim laporan tanpa foto sama sekali.',
            'id_desa'   => $this->desaId,
        ];

        $this->actingAs($this->warga)
            ->postJson('/api/v1/laporan-kekeringan', $wargaPayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['foto', 'foto_url']);
    }

    public function test_guest_dapat_membuat_laporan_kekeringan_dengan_foto_url_saja(): void
    {
        $payload = [
            'nama_pelapor'   => 'Tamu URL Foto',
            'kontak_pelapor' => '085211223344',
            'deskripsi'      => 'Sumur warga kering dan hanya menyertakan foto_url eksternal.',
            'alamat_lokasi'  => 'Dusun Krajan RT 04',
            'id_desa'        => $this->desaId,
            'foto_url'       => ['https://example.com/kekeringan.webp'],
        ];

        $response = $this->postJson('/api/v1/laporan-kekeringan', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.foto.0', 'https://example.com/kekeringan.webp');
    }
}
