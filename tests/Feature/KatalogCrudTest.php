<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Models\User;
use Modules\MasterData\Database\Seeders\KatalogDataSeeder;
use Modules\MasterData\Models\KatalogData;
use Tests\TestCase;

class KatalogCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $superAdmin;

    private User $warga;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->admin = User::create([
            'id' => 'ADM2612000001',
            'nama_panjang' => 'Admin Katalog',
            'email' => 'admin.katalog@example.com',
            'password' => 'Password123',
            'nik' => '3509010000002001',
            'alamat' => 'BPBD Jember',
            'no_hp' => '081200002001',
            'id_role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'id' => 'SAD2612000001',
            'nama_panjang' => 'Super Admin Katalog',
            'email' => 'sadmin.katalog@example.com',
            'password' => 'Password123',
            'nik' => '3509010000002002',
            'alamat' => 'BPBD Jember',
            'no_hp' => '081200002002',
            'id_role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->warga = User::create([
            'id' => 'WRG2612000001',
            'nama_panjang' => 'Warga Katalog',
            'email' => 'warga.katalog@example.com',
            'password' => 'Password123',
            'nik' => '3509010000002003',
            'alamat' => 'Kaliwates',
            'no_hp' => '081200002003',
            'id_role' => User::ROLE_WARGA,
            'is_active' => true,
        ]);
    }

    public function test_admin_dan_super_admin_dapat_melakukan_crud_katalog_dengan_upload_gambar(): void
    {
        $this->seed(KatalogDataSeeder::class);

        $gambarAwal = UploadedFile::fake()->image('katalog1.png', 800, 600);

        $createRes = $this->actingAs($this->admin)->post('/api/v1/katalog', [
            'judul' => 'Peta Rawan Kekeringan 2026',
            'deskripsi' => 'Sebaran wilayah rawan kekeringan Jember.',
            'kategori' => 'Analisis Bencana',
            'gambar' => $gambarAwal,
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.judul', 'Peta Rawan Kekeringan 2026')
            ->assertJsonPath('data.deskripsi', 'Sebaran wilayah rawan kekeringan Jember.');

        $createdId = $createRes->json('data.id');
        $oldModel = KatalogData::findOrFail($createdId);
        $oldStoragePath = $oldModel->gambar;
        $this->assertNotNull($oldStoragePath);
        Storage::disk('public')->assertExists($oldStoragePath);
        $this->assertStringContainsString('/thumbs/', (string) $createRes->json('data.thumbnail_url'));
        $this->assertNotSame($createRes->json('data.gambar'), $createRes->json('data.thumbnail_url'));

        // Detail publik harus menemukan item baru & list total menjadi 7
        $this->getJson("/api/v1/katalog/{$createdId}")
            ->assertStatus(200)
            ->assertJsonPath('data.judul', 'Peta Rawan Kekeringan 2026');

        $this->getJson('/api/v1/katalog')
            ->assertStatus(200)
            ->assertJsonPath('total', 7);

        // Super Admin memperbarui judul dan mengganti gambar via _method=PUT
        $gambarBaru = UploadedFile::fake()->image('katalog2.jpg', 1000, 800);
        $updateRes = $this->actingAs($this->superAdmin)->post("/api/v1/katalog/{$createdId}", [
            '_method' => 'PUT',
            'judul' => 'Peta Rawan Kekeringan Terbaru',
            'deskripsi' => 'Deskripsi terbarui.',
            'gambar' => $gambarBaru,
        ]);

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.judul', 'Peta Rawan Kekeringan Terbaru')
            ->assertJsonPath('data.deskripsi', 'Deskripsi terbarui.');

        $newStoragePath = $oldModel->fresh()->gambar;
        $this->assertNotSame($oldStoragePath, $newStoragePath);
        Storage::disk('public')->assertMissing($oldStoragePath);
        Storage::disk('public')->assertExists($newStoragePath);

        // Hapus katalog
        $this->actingAs($this->admin)->deleteJson("/api/v1/katalog/{$createdId}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        Storage::disk('public')->assertMissing($newStoragePath);
        $this->assertSoftDeleted('katalog_data', ['id' => $createdId]);

        $this->getJson('/api/v1/katalog')
            ->assertStatus(200)
            ->assertJsonPath('total', 6);
    }

    public function test_warga_dan_tamu_dilarang_membuat_mengubah_atau_menghapus_katalog(): void
    {
        $this->seed(KatalogDataSeeder::class);

        $this->postJson('/api/v1/katalog', [
            'judul' => 'Tidak Boleh',
            'deskripsi' => 'Harus 401',
        ])->assertStatus(401);

        $this->actingAs($this->warga)->postJson('/api/v1/katalog', [
            'judul' => 'Tidak Boleh',
            'deskripsi' => 'Harus 403',
        ])->assertStatus(403);

        $this->actingAs($this->warga)->putJson('/api/v1/katalog/katalog-embung', [
            'judul' => 'Ubah Illegal',
        ])->assertStatus(403);

        $this->actingAs($this->warga)->deleteJson('/api/v1/katalog/katalog-embung')
            ->assertStatus(403);
    }
}
