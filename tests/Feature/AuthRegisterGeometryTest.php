<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\User;
use Tests\TestCase;

class AuthRegisterGeometryTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Desa uji yang dipakai seluruh test pada kelas ini.
     *
     * Poligon: lng 110.40..110.42, lat -7.81..-7.79.
     */
    protected string $desaId;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql') {
            $this->markTestSkipped('Registrasi lokasi membutuhkan PostgreSQL dengan ekstensi PostGIS.');
        }

        parent::setUp();

        $this->desaId = '35.09.08.2004';
        DB::statement("
            INSERT INTO kecamatan (id, nama_kecamatan, lokasi)
            VALUES (
                '35.09.08',
                'Puger',
                ST_Multi(ST_GeomFromText('POLYGON((110.39 -7.82, 110.43 -7.82, 110.43 -7.78, 110.39 -7.78, 110.39 -7.82))', 4326))
            )
            ON CONFLICT (id) DO UPDATE SET lokasi = EXCLUDED.lokasi, nama_kecamatan = EXCLUDED.nama_kecamatan
        ");

        DB::statement("
            INSERT INTO desa (id, id_kecamatan, nama_desa, lokasi)
            VALUES (
                '{$this->desaId}',
                '35.09.08',
                'Puger Kulon',
                ST_Multi(ST_GeomFromText('POLYGON((110.40 -7.81, 110.42 -7.81, 110.42 -7.79, 110.40 -7.79, 110.40 -7.81))', 4326))
            )
            ON CONFLICT (id) DO UPDATE SET lokasi = EXCLUDED.lokasi, nama_desa = EXCLUDED.nama_desa
        ");
    }

    /**
     * Titik contoh yang berada tepat di dalam poligon desa uji.
     */
    protected function payloadRegistrasi(array $koordinat, string $email, string $nik): array
    {
        return [
            'nama_panjang' => 'Budi Santoso',
            'email' => $email,
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'nik' => $nik,
            'alamat' => 'Jl. Cendana No. 15',
            'no_hp' => '081234567890',
            'pernyataan_kebenaran' => true,
            'lokasi' => [
                'type' => 'Point',
                'coordinates' => $koordinat,
            ],
        ];
    }

    public function test_user_can_register_with_geojson_point_location(): void
    {
        $payload = $this->payloadRegistrasi([110.4084, -7.8014], 'budi.santoso@example.com', '3509012345670001');

        $response = $this->postJson('/api/v1/auth/register', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', $payload['email']);

        $this->assertDatabaseHas('users', [
            'email' => $payload['email'],
            'nama_panjang' => $payload['nama_panjang'],
            'id_desa' => $this->desaId,
        ]);
    }

    public function test_registrasi_memakai_desa_terdekat_bila_titik_di_luar_poligon(): void
    {
        // ~22 meter di selatan batas poligon desa uji: masih dalam radius perkiraan
        // sehingga tidak boleh lagi menggagalkan pendaftaran.
        $payload = $this->payloadRegistrasi([110.4084, -7.8102], 'dekat@example.com', '3509012345670002');

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('users', [
            'email' => $payload['email'],
            'id_desa' => $this->desaId,
        ]);
    }

    public function test_registrasi_ditolak_bila_titik_jauh_dari_semua_desa(): void
    {
        // Titik di Samudra Hindia, ratusan kilometer dari poligon desa uji.
        $payload = $this->payloadRegistrasi([100.0, 0.0], 'jauh@example.com', '3509012345670003');

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('lokasi');

        $this->assertDatabaseMissing('users', ['email' => $payload['email']]);
    }

    public function test_registrasi_ditolak_jika_pernyataan_kebenaran_tidak_dicentang(): void
    {
        $payload = $this->payloadRegistrasi([110.4084, -7.8014], 'nopernyataan@example.com', '3509012345670004');
        $payload['pernyataan_kebenaran'] = false;

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('pernyataan_kebenaran');
    }

    public function test_registrasi_ditolak_jika_password_tanpa_nomor(): void
    {
        $payload = $this->payloadRegistrasi([110.4084, -7.8014], 'nonumber@example.com', '3509012345670005');
        $payload['password'] = 'PasswordHanyaHuruf';
        $payload['password_confirmation'] = 'PasswordHanyaHuruf';

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_registrasi_ditolak_jika_password_tanpa_karakter_huruf(): void
    {
        $payload = $this->payloadRegistrasi([110.4084, -7.8014], 'noletters@example.com', '3509012345670006');
        $payload['password'] = '1234567890';
        $payload['password_confirmation'] = '1234567890';

        $this->postJson('/api/v1/auth/register', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_resolve_wilayah_menandai_hasil_perkiraan(): void
    {
        $this->getJson('/api/v1/wilayah/resolve?lat=-7.8014&lng=110.4084')
            ->assertOk()
            ->assertJsonPath('data.id_desa', $this->desaId)
            ->assertJsonPath('data.metode', 'covers')
            ->assertJsonPath('data.perkiraan', false);

        $this->getJson('/api/v1/wilayah/resolve?lat=-7.8102&lng=110.4084')
            ->assertOk()
            ->assertJsonPath('data.id_desa', $this->desaId)
            ->assertJsonPath('data.metode', 'terdekat')
            ->assertJsonPath('data.perkiraan', true);

        $this->getJson('/api/v1/wilayah/resolve?lat=0&lng=100')
            ->assertStatus(404);
    }

    public function test_registrasi_dengan_id_role_ditolak_untuk_mencegah_privilege_escalation(): void
    {
        $payload = $this->payloadRegistrasi([110.4084, -7.8014], 'escalation@example.com', '3509012345670007');
        $payload['id_role'] = User::ROLE_ADMIN;

        $response = $this->postJson('/api/v1/auth/register', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('id_role');

        $this->assertDatabaseMissing('users', [
            'email' => 'escalation@example.com',
        ]);
    }

    public function test_registrasi_berhasil_tanpa_foto_profil(): void
    {
        $payload = $this->payloadRegistrasi([110.4084, -7.8014], 'tanpa.foto@example.com', '3509012345670008');

        $response = $this->postJson('/api/v1/auth/register', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonMissingPath('data.foto_profil');

        $user = User::where('email', 'tanpa.foto@example.com')->first();
        $this->assertNotNull($user);
    }

    public function test_registrasi_gagal_bila_email_sudah_terdaftar(): void
    {
        $payload1 = $this->payloadRegistrasi([110.4084, -7.8014], 'duplikat@example.com', '3509012345670009');
        $this->postJson('/api/v1/auth/register', $payload1)->assertStatus(201);

        $payload2 = $this->payloadRegistrasi([110.4084, -7.8014], 'duplikat@example.com', '3509012345670010');
        $this->postJson('/api/v1/auth/register', $payload2)
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }
}
