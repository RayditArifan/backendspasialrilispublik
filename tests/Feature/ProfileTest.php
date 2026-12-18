<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\User;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->user = User::create([
            'id'           => 'WRG-PRF-001',
            'nama_panjang' => 'Warga Profil Test',
            'email'        => 'warga.profil@example.com',
            'password'     => 'Password123',
            'nik'          => '3509010000008801',
            'alamat'       => 'Jl. Profil No. 1',
            'no_hp'        => '081200008801',
            'id_role'      => User::ROLE_WARGA,
            'is_active'    => true,
        ]);
    }

    // --- LIHAT PROFIL -------------------------------------------------------

    /** [LP-R] Lihat profil berhasil dengan token valid. */
    public function test_lihat_profil_berhasil_dengan_token_valid(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/profile');

        $response->assertOk()
            ->assertJsonPath('data.id', $this->user->id)
            ->assertJsonPath('data.email', $this->user->email)
            ->assertJsonPath('data.nama_panjang', $this->user->nama_panjang);
    }

    /** [LP-S] Lihat profil tanpa token ditolak. */
    public function test_lihat_profil_tanpa_token_ditolak(): void
    {
        $this->getJson('/api/v1/profile')->assertStatus(401);
    }

    // --- UBAH PROFIL — NORMAL FLOW -----------------------------------------

    /** [UP-*] Ubah nama panjang dan nomor HP berhasil. */
    public function test_ubah_nama_dan_no_hp_berhasil(): void
    {
        $response = $this->actingAs($this->user)
            ->putJson('/api/v1/profile', [
                'nama_panjang' => 'Nama Baru Test',
                'no_hp'        => '081299998888',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Data berhasil diubah')
            ->assertJsonPath('data.nama_panjang', 'Nama Baru Test');

        $this->assertDatabaseHas('users', [
            'id'           => $this->user->id,
            'nama_panjang' => 'Nama Baru Test',
            'no_hp'        => '081299998888',
        ]);
    }

    /** [UP-T2] Ubah password dengan current_password yang benar berhasil. */
    public function test_ubah_password_dengan_password_lama_benar_berhasil(): void
    {
        $response = $this->actingAs($this->user)
            ->putJson('/api/v1/profile', [
                'current_password'      => 'Password123',
                'password'              => 'PasswordBaru456',
                'password_confirmation' => 'PasswordBaru456',
            ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertTrue(Hash::check('PasswordBaru456', $this->user->fresh()->password));
    }

    /** [UP-V] Ubah email berhasil memperbarui database. */
    public function test_ubah_email_memperbarui_database(): void
    {
        $this->actingAs($this->user)
            ->putJson('/api/v1/profile', ['email' => 'email.baru@example.com'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('users', [
            'id'    => $this->user->id,
            'email' => 'email.baru@example.com',
        ]);
    }

    /** Respon profil tidak menyertakan foto_profil. */
    public function test_profil_tidak_mengembalikan_field_foto_profil(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/profile');

        $response->assertOk()
            ->assertJsonMissingPath('data.foto_profil');
    }

    // --- UBAH PROFIL — ALTERNATIVE FLOW: DATA TIDAK VALID ------------------

    /** [UP-T1] Ubah password dengan current_password salah -> 422. */
    public function test_ubah_password_dengan_password_lama_salah_ditolak(): void
    {
        $this->actingAs($this->user)
            ->putJson('/api/v1/profile', [
                'current_password'      => 'PasswordSalahBanget',
                'password'              => 'PasswordBaru456',
                'password_confirmation' => 'PasswordBaru456',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        $this->assertTrue(Hash::check('Password123', $this->user->fresh()->password));
    }

    /** [UP-X] Format email tidak valid -> 422. */
    public function test_ubah_profil_gagal_format_email_tidak_valid(): void
    {
        $this->actingAs($this->user)
            ->putJson('/api/v1/profile', ['email' => 'bukan-format-email'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    /** [UP-X] NIK tidak tepat 16 digit -> 422. */
    public function test_ubah_profil_gagal_nik_tidak_16_digit(): void
    {
        $this->actingAs($this->user)
            ->putJson('/api/v1/profile', ['nik' => '123'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nik']);
    }

    /** [UP-Y] Kirim password baru tanpa current_password -> 422. */
    public function test_ubah_password_tanpa_current_password_ditolak(): void
    {
        $this->actingAs($this->user)
            ->putJson('/api/v1/profile', [
                'password'              => 'PasswordBaru456',
                'password_confirmation' => 'PasswordBaru456',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);
    }

    /** [UP-*] Ubah password tanpa konfirmasi -> 422. */
    public function test_ubah_password_tanpa_konfirmasi_ditolak(): void
    {
        $this->actingAs($this->user)
            ->putJson('/api/v1/profile', [
                'current_password' => 'Password123',
                'password'         => 'PasswordBaru456',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password_confirmation']);
    }

    /** [UP-*] Ubah profil tanpa token -> 401. */
    public function test_ubah_profil_tanpa_token_ditolak(): void
    {
        $this->putJson('/api/v1/profile', ['nama_panjang' => 'Tidak Boleh'])
            ->assertStatus(401);
    }

    /** [UP-*] Method PATCH ditolak karena rute profil hanya menerima PUT -> 405. */
    public function test_ubah_profil_dengan_patch_ditolak_405(): void
    {
        $this->actingAs($this->user)
            ->patchJson('/api/v1/profile', ['nama_panjang' => 'Uji Patch'])
            ->assertStatus(405);
    }
}
