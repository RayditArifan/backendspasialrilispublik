<?php

namespace Tests\Unit;

use App\Services\FileStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Modules\MasterData\Database\Seeders\KatalogDataSeeder;
use Modules\MasterData\Repositories\Contracts\KatalogDataRepositoryInterface;
use Modules\MasterData\Repositories\EloquentKatalogDataRepository;
use Modules\MasterData\Services\KatalogDataService;
use Tests\TestCase;

class KatalogDataRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_container_resolves_katalog_repository_interface_to_eloquent_implementation(): void
    {
        $resolved = $this->app->make(KatalogDataRepositoryInterface::class);

        $this->assertInstanceOf(EloquentKatalogDataRepository::class, $resolved);
    }

    public function test_katalog_service_delegates_data_access_to_repository_and_filters_results(): void
    {
        $mockRepo = Mockery::mock(KatalogDataRepositoryInterface::class);
        $mockRepo->shouldReceive('all')
            ->once()
            ->andReturn([
                [
                    'id' => 'katalog-embung',
                    'slug' => 'embung',
                    'judul' => 'Data Embung',
                    'kategori' => 'Sumber Daya Air',
                    'deskripsi' => 'Sebaran embung',
                    'deskripsi_singkat' => 'Sebaran embung',
                ],
                [
                    'id' => 'katalog-batas',
                    'slug' => 'batas-wilayah',
                    'judul' => 'Data Batas Wilayah',
                    'kategori' => 'Batas Wilayah',
                    'deskripsi' => 'Poligon Jember',
                    'deskripsi_singkat' => 'Poligon Jember',
                ],
            ]);

        $service = new KatalogDataService($mockRepo, app(FileStorageService::class));
        $filtered = $service->getDaftarKatalog('Sumber Daya Air', 'embung');

        $this->assertCount(1, $filtered);
        $this->assertSame('embung', $filtered[0]['slug']);
    }

    public function test_katalog_endpoint_tetap_mengembalikan_6_dataset_resmi(): void
    {
        $this->seed(KatalogDataSeeder::class);

        $response = $this->getJson('/api/v1/katalog');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('total', 6);
    }
}
