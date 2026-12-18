<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Auth\Models\User;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use DatabaseTransactions;

    private User $userAktif;
    private User $userNonaktif;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userAktif = User::create([
            'id'           => 'WRG-LGN-001',
            'nama_panjang' => 'Warga Login Test',
            'email'        => 'warga.login@example.com',
            'password'     => 'Password123',
            'nik'          => '3509010000009901',
            'alamat'       => 'Jl. Test Login No. 1',
            'no_hp'        => '081200009901',
            'id_role'      => User::ROLE_WARGA,
            'is_active'    => true,
        ]);

        $this->userNonaktif = User::create([
            'id'           => 'WRG-LGN-002',
            'nama_panjang' => 'Warga Nonaktif',
            'email'        => 'warga.nonaktif@example.com',
            'password'     => 'Password123',
            'nik'          => '3509010000009902',
            'alamat'       => 'Jl. Test Login No. 2',
            'no_hp'        => '081200009902',
            'id_role'      => User::ROLE_WARGA,
            'is_active'    => false,
        ]);
    }

    // ─── NORMAL FLOW ────────────────────────────────────────────────────────

    /**
     * [LG-D] Login berhasil dengan email & password yang benar.
     */
    public function test_login_berhasil_dengan_kredensial_benar(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'email'    => 'warga.login@example.com',
            'password' => 'Password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Login berhasil.')
            ->assertJsonStructure([
                'data' => [
                    'user'         => ['id', 'nama_panjang', 'email', 'id_role'],
                    'access_token',
                    'token_type',
                ],
            ]);

        $token = $response->json('data.access_token');
        $this->assertNotEmpty($token);
        // Validasi format JWT (3 segmen terpisah titik: Header.Payload.Signature)
        $this->assertCount(3, explode('.', $token));
    }

    /**
     * [LG-S] Login menghasilkan valid JWT access_token secara stateless.
     */
    public function test_login_menghasilkan_jwt_access_token_stateless(): void
    {
        $response1 = $this->postJson('/api/v1/login', [
            'email'    => 'warga.login@example.com',
            'password' => 'Password123',
        ])->assertOk();

        $token1 = $response1->json('data.access_token');
        $this->assertNotEmpty($token1);
        $this->assertCount(3, explode('.', $token1));

        $response2 = $this->postJson('/api/v1/login', [
            'email'    => 'warga.login@example.com',
            'password' => 'Password123',
        ])->assertOk();

        $token2 = $response2->json('data.access_token');
        $this->assertNotEmpty($token2);
        $this->assertCount(3, explode('.', $token2));
    }

    // ─── ALTERNATIVE FLOW: DATA KOSONG ──────────────────────────────────────

    /**
     * [LG-E] Login gagal jika email kosong.
     */
    public function test_login_gagal_jika_email_kosong(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'email'    => '',
            'password' => 'Password123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /**
     * [LG-E] Login gagal jika password kosong.
     */
    public function test_login_gagal_jika_password_kosong(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'email'    => 'warga.login@example.com',
            'password' => '',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    /**
     * [LG-E] Login gagal jika email dan password sama-sama kosong.
     */
    public function test_login_gagal_jika_semua_kosong(): void
    {
        $response = $this->postJson('/api/v1/login', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    // ─── ALTERNATIVE FLOW: AKUN BELUM TERDAFTAR ─────────────────────────────

    /**
     * [LG-A] Login gagal jika email tidak terdaftar di sistem.
     */
    public function test_login_gagal_akun_belum_terdaftar(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'email'    => 'tidakada.samasekali@example.com',
            'password' => 'Password123',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('message', 'Akun belum terdaftar');
    }

    // ─── ALTERNATIVE FLOW: DATA TIDAK VALID ─────────────────────────────────

    /**
     * [LG-C] Login gagal jika password salah meski email terdaftar.
     */
    public function test_login_gagal_password_salah(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'email'    => 'warga.login@example.com',
            'password' => 'PasswordSalah999',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('message', 'Email/password salah. Silakan coba lagi');
    }

    /**
     * [LG-B] Login gagal jika akun dinonaktifkan oleh admin.
     */
    public function test_login_gagal_akun_nonaktif(): void
    {
        $response = $this->postJson('/api/v1/login', [
            'email'    => 'warga.nonaktif@example.com',
            'password' => 'Password123',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('message', 'Akun tidak aktif, hubungi admin.');
    }

    // ─── LOGOUT ─────────────────────────────────────────────────────────────

    /**
     * [LO-E] Logout berhasil menggunakan token JWT.
     */
    public function test_logout_berhasil_dan_mencabut_semua_token(): void
    {
        $token = auth('api')->login($this->userAktif);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/logout');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Berhasil Logout');
    }

    /**
     * [LO-F] Logout tanpa token ditolak oleh middleware auth.
     */
    public function test_logout_tanpa_token_ditolak(): void
    {
        $response = $this->postJson('/api/v1/logout');

        $response->assertStatus(401);
    }

    // ─── TOKEN BLACKLIST & INACTIVE ACCOUNT ─────────────────────────────────

    /**
     * [BL-1] Token otomatis dimasukkan ke blacklist jika akun dinonaktifkan oleh admin.
     */
    public function test_token_jwt_masuk_blacklist_jika_akun_dinonaktifkan(): void
    {
        // 1. Login user aktif
        $loginResponse = $this->postJson('/api/v1/login', [
            'email'    => 'warga.login@example.com',
            'password' => 'Password123',
        ])->assertOk();

        $token = $loginResponse->json('data.access_token');
        $this->assertNotEmpty($token);

        // 2. Akses profile berhasil saat akun masih aktif
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/profile')
            ->assertOk();

        // 3. Admin menonaktifkan akun user
        $this->userAktif->is_active = false;
        $this->userAktif->save();

        // 4. Request berikutnya langsung ditolak dan token di-blacklist oleh EnsureUserIsActive
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/profile')
            ->assertStatus(401)
            ->assertJsonPath('message', 'Akun tidak aktif, hubungi admin.');

        // 5. Panggilan berikutnya dengan token yang sama ditolak karena token telah diblacklist
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/profile')
            ->assertStatus(401);
    }

    /**
     * [BL-2] Token yang sudah di-logout masuk blacklist dan tidak bisa dipakai lagi.
     */
    public function test_token_setelah_logout_masuk_blacklist_dan_ditolak(): void
    {
        $token = auth('api')->login($this->userAktif);

        // Logout untuk memasukkan token ke blacklist
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/v1/logout')
            ->assertOk();

        // Coba akses endpoint terproteksi dengan token yang sudah di-logout
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v1/profile')
            ->assertStatus(401);
    }
}
