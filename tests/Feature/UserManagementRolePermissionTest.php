<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Models\User;
use Tests\TestCase;

class UserManagementRolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $adminBpbd;
    protected User $petugas;
    protected User $warga;
    protected string $desaId;

    protected function setUp(): void
    {
        parent::setUp();

        // Siapkan wilayah dummy untuk tes relasi (kode PUM Puger / Puger Kulon)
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

        $this->superAdmin = User::create([
            'id' => 'SAD-TEST-001',
            'nama_panjang' => 'Super Admin Test',
            'email' => 'superadmin.test@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000001',
            'alamat' => 'Kantor Pusat',
            'no_hp' => '081200000001',
            'id_role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->adminBpbd = User::create([
            'id' => 'ADM-TEST-001',
            'nama_panjang' => 'Admin BPBD Test',
            'email' => 'admin.test@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000002',
            'alamat' => 'Kantor BPBD',
            'no_hp' => '081200000002',
            'id_role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->petugas = User::create([
            'id' => 'PTG-TEST-001',
            'nama_panjang' => 'Petugas Lapangan Test',
            'email' => 'petugas.test@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000003',
            'alamat' => 'Pos Pantau',
            'no_hp' => '081200000003',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $this->warga = User::create([
            'id' => 'WRG-TEST-001',
            'nama_panjang' => 'Warga Test',
            'email' => 'warga.test@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000004',
            'alamat' => 'Dusun Krajan',
            'no_hp' => '081200000004',
            'id_role' => User::ROLE_WARGA,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);
    }

    public function test_admin_bpbd_dapat_melihat_daftar_warga_dan_petugas(): void
    {
        $response = $this->actingAs($this->adminBpbd)
            ->getJson('/api/v1/admin/users');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $data = $response->json('data');
        $roles = collect($data)->pluck('id_role')->unique()->all();

        // Admin BPBD tidak boleh melihat Super Admin atau Admin lain dalam daftar
        $this->assertNotContains(User::ROLE_SUPER_ADMIN, $roles);
        $this->assertNotContains(User::ROLE_ADMIN, $roles);
    }

    public function test_admin_bpbd_dapat_membuat_akun_petugas_lapangan(): void
    {
        $payload = [
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'nama_panjang' => 'Petugas Baru',
            'email' => 'petugas.baru@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'nik' => '3509019999990001',
            'alamat' => 'Jl. Pantau No. 1',
            'no_hp' => '081299990001',
            'lokasi' => [
                'type' => 'Point',
                'coordinates' => [110.4084, -7.8014],
            ],
        ];

        $response = $this->actingAs($this->adminBpbd)
            ->postJson('/api/v1/admin/users', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id_role', User::ROLE_PETUGAS);

        $this->assertDatabaseHas('users', ['email' => 'petugas.baru@example.com']);
    }

    public function test_admin_bpbd_dilarang_membuat_akun_admin(): void
    {
        $payload = [
            'id_role' => User::ROLE_ADMIN,
            'nama_panjang' => 'Admin Ilegal',
            'email' => 'admin.ilegal@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'nik' => '3509019999990002',
            'alamat' => 'Kantor',
            'no_hp' => '081299990002',
        ];

        $response = $this->actingAs($this->adminBpbd)
            ->postJson('/api/v1/admin/users', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('id_role');

        $this->assertDatabaseMissing('users', ['email' => 'admin.ilegal@example.com']);
    }

    public function test_admin_bpbd_dilarang_membuat_akun_warga(): void
    {
        $payload = [
            'id_role' => User::ROLE_WARGA,
            'nama_panjang' => 'Warga Lewat Admin',
            'email' => 'warga.lewatadmin@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'nik' => '3509019999990005',
            'alamat' => 'Rumah Warga',
            'no_hp' => '081299990005',
            'lokasi' => [
                'type' => 'Point',
                'coordinates' => [110.4084, -7.8014],
            ],
        ];

        $response = $this->actingAs($this->adminBpbd)
            ->postJson('/api/v1/admin/users', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('id_role');

        $this->assertDatabaseMissing('users', ['email' => 'warga.lewatadmin@example.com']);
    }

    public function test_admin_bpbd_dapat_menaikkan_warga_menjadi_petugas(): void
    {
        $response = $this->actingAs($this->adminBpbd)
            ->putJson("/api/v1/admin/users/{$this->warga->id}", [
                'id_role' => User::ROLE_PETUGAS,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id_role', User::ROLE_PETUGAS);

        $this->assertDatabaseHas('users', [
            'id' => $this->warga->id,
            'id_role' => User::ROLE_PETUGAS,
        ]);
    }

    public function test_admin_bpbd_dilarang_menaikkan_warga_atau_petugas_menjadi_admin(): void
    {
        $response = $this->actingAs($this->adminBpbd)
            ->putJson("/api/v1/admin/users/{$this->petugas->id}", [
                'id_role' => User::ROLE_ADMIN,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('id_role');

        // Pastikan role petugas tidak berubah
        $this->assertEquals(User::ROLE_PETUGAS, $this->petugas->fresh()->id_role);
    }

    public function test_perbarui_pengguna_dengan_patch_ditolak_405(): void
    {
        $this->actingAs($this->adminBpbd)
            ->patchJson("/api/v1/admin/users/{$this->warga->id}", [
                'id_role' => User::ROLE_PETUGAS,
            ])
            ->assertStatus(405);
    }

    public function test_admin_bpbd_dilarang_menghapus_akun_admin(): void
    {
        $otherAdmin = User::create([
            'id' => 'ADM-TEST-002',
            'nama_panjang' => 'Admin Lain',
            'email' => 'admin.lain@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000099',
            'alamat' => 'Kantor',
            'no_hp' => '081200000099',
            'id_role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->adminBpbd)
            ->deleteJson("/api/v1/admin/users/{$otherAdmin->id}");

        $response->assertStatus(403);
        $this->assertDatabaseHas('users', ['id' => $otherAdmin->id, 'deleted_at' => null]);
    }

    public function test_super_admin_dapat_membuat_akun_admin_bpbd(): void
    {
        $payload = [
            'id_role' => User::ROLE_ADMIN,
            'nama_panjang' => 'Admin BPBD Baru',
            'email' => 'admin.resmi@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'nik' => '3509019999990003',
            'alamat' => 'Kantor BPBD Jember',
            'no_hp' => '081299990003',
        ];

        $response = $this->actingAs($this->superAdmin)
            ->postJson('/api/v1/admin/users', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id_role', User::ROLE_ADMIN);

        $this->assertDatabaseHas('users', ['email' => 'admin.resmi@example.com']);
    }

    public function test_admin_bpbd_memfilter_role_admin_menghasilkan_daftar_kosong(): void
    {
        $response = $this->actingAs($this->adminBpbd)
            ->getJson('/api/v1/admin/users?role=adm');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertEmpty($response->json('data'));
    }

    public function test_super_admin_dapat_melihat_semua_role(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/v1/admin/users');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $roles = collect($response->json('data'))->pluck('id_role')->unique()->all();
        $this->assertContains(User::ROLE_SUPER_ADMIN, $roles);
        $this->assertContains(User::ROLE_ADMIN, $roles);
        $this->assertContains(User::ROLE_PETUGAS, $roles);
        $this->assertContains(User::ROLE_WARGA, $roles);
    }

    public function test_super_admin_dapat_memfilter_berdasarkan_role_petugas(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/v1/admin/users?role=ptg');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $roles = collect($response->json('data'))->pluck('id_role')->unique()->all();
        $this->assertEquals([User::ROLE_PETUGAS], $roles);
    }

    public function test_pencarian_pengguna_berdasarkan_keyword(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->getJson('/api/v1/admin/users?q=' . urlencode('Warga Test'));

        $response->assertOk()
            ->assertJsonPath('success', true);

        $data = $response->json('data');
        $this->assertNotEmpty($data);
        $this->assertEquals($this->warga->id, $data[0]['id']);
    }

    public function test_tambah_pengguna_gagal_jika_email_sudah_terdaftar(): void
    {
        $payload = [
            'id_role' => User::ROLE_ADMIN,
            'nama_panjang' => 'Admin Duplikat',
            'email' => $this->adminBpbd->email,
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
            'nik' => '3509019999990005',
            'alamat' => 'Kantor BPBD',
            'no_hp' => '081299990005',
        ];

        $this->actingAs($this->superAdmin)
            ->postJson('/api/v1/admin/users', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_tambah_pengguna_gagal_jika_data_wajib_kosong(): void
    {
        $this->actingAs($this->superAdmin)
            ->postJson('/api/v1/admin/users', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['id_role', 'email', 'nama_panjang', 'nik', 'password']);
    }

    public function test_super_admin_dilarang_menghapus_akun_sendiri(): void
    {
        $this->actingAs($this->superAdmin)
            ->deleteJson('/api/v1/admin/users/' . $this->superAdmin->id)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['user']);
    }

    public function test_dilarang_menghapus_akun_super_admin(): void
    {
        $anotherAdmin = User::create([
            'id' => 'SAD-TEST-002',
            'nama_panjang' => 'Super Admin Kedua',
            'email' => 'superadmin2@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000099',
            'alamat' => 'Kantor',
            'no_hp' => '081200000099',
            'id_role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->actingAs($anotherAdmin)
            ->deleteJson('/api/v1/admin/users/' . $this->superAdmin->id)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['user']);
    }

    public function test_super_admin_dapat_menghapus_akun_warga_dan_mengganti_email(): void
    {
        $wargaId = $this->warga->id;
        $response = $this->actingAs($this->superAdmin)
            ->deleteJson('/api/v1/admin/users/' . $wargaId);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Akun berhasil dihapus');

        $this->assertSoftDeleted('users', ['id' => $wargaId]);
        $this->assertDatabaseHas('users', [
            'id' => $wargaId,
            'email' => 'deleted+' . $wargaId . '@deleted.invalid',
        ]);
    }
}
