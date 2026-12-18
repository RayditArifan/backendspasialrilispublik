<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Models\LogAktivitasAdmin;
use Modules\Auth\Models\User;
use Tests\TestCase;

class LogAktivitasTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private User $superAdmin;
    private User $petugas;
    private User $warga;
    private string $desaId;

    protected function setUp(): void
    {
        parent::setUp();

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
            'lokasi' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((113.6 -8.2, 113.8 -8.2, 113.8 -8.0, 113.6 -8.0, 113.6 -8.2))', 4326))"),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->superAdmin = User::create([
            'id' => 'SAD-LOG-001',
            'nama_panjang' => 'Super Admin Log',
            'email' => 'superadmin.log@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000071',
            'alamat' => 'Kantor BPBD Jember',
            'no_hp' => '081234567871',
            'id_role' => User::ROLE_SUPER_ADMIN,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'id' => 'ADM-LOG-001',
            'nama_panjang' => 'Admin Log',
            'email' => 'admin.log@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000072',
            'alamat' => 'Kantor BPBD Jember',
            'no_hp' => '081234567872',
            'id_role' => User::ROLE_ADMIN,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $this->petugas = User::create([
            'id' => 'PTG-LOG-001',
            'nama_panjang' => 'Petugas Log',
            'email' => 'petugas.log@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000073',
            'alamat' => 'Posko BPBD',
            'no_hp' => '081234567873',
            'id_role' => User::ROLE_PETUGAS,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);

        $this->warga = User::create([
            'id' => 'WRG-LOG-001',
            'nama_panjang' => 'Warga Log',
            'email' => 'warga.log@example.com',
            'password' => 'Password123',
            'nik' => '3509010000000074',
            'alamat' => 'Dusun Krajan',
            'no_hp' => '081234567874',
            'id_role' => User::ROLE_WARGA,
            'id_desa' => $this->desaId,
            'is_active' => true,
        ]);
    }

    public function test_admin_dan_superadmin_dapat_melihat_daftar_log_aktivitas(): void
    {
        LogAktivitasAdmin::catat(
            $this->admin->id,
            'update_user',
            'Ubah role warga jadi petugas',
            $this->warga->id,
            '127.0.0.1'
        );

        $responseAdmin = $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/log-aktivitas');

        $responseAdmin->assertOk()
            ->assertJsonPath('success', true);

        $logs = $responseAdmin->json('data.data');
        $this->assertNotEmpty($logs);
        $this->assertEquals('update_user', $logs[0]['aksi']);
        $this->assertEquals($this->admin->id, $logs[0]['id_admin']);

        $responseSuperAdmin = $this->actingAs($this->superAdmin)
            ->getJson('/api/v1/admin/log-aktivitas');

        $responseSuperAdmin->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_petugas_dan_warga_dilarang_mengakses_log_aktivitas(): void
    {
        $responsePetugas = $this->actingAs($this->petugas)
            ->getJson('/api/v1/admin/log-aktivitas');

        $responsePetugas->assertStatus(403);

        $responseWarga = $this->actingAs($this->warga)
            ->getJson('/api/v1/admin/log-aktivitas');

        $responseWarga->assertStatus(403);
    }
}
