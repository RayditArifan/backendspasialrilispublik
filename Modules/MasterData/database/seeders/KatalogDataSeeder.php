<?php

namespace Modules\MasterData\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\MasterData\Models\KatalogData;

class KatalogDataSeeder extends Seeder
{
    public function run(): void
    {
        $configPath = module_path('MasterData', 'config/katalog.php');
        $config = file_exists($configPath) ? require $configPath : ['datasets' => []];
        $datasets = $config['datasets'] ?? [];

        foreach ($datasets as $item) {
            KatalogData::withTrashed()->updateOrCreate(
                ['id' => $item['id']],
                [
                    'slug' => $item['slug'],
                    'judul' => $item['judul'],
                    'kategori' => $item['kategori'] ?? 'Umum',
                    'deskripsi' => $item['deskripsi_singkat'] ?? '',
                    'tipe_geometri' => $item['tipe_geometri'] ?? null,
                    'gambar' => $item['thumbnail_url'] ?? null,
                    'layer_key' => $item['layer_key'] ?? null,
                    'geojson_endpoint' => $item['geojson_endpoint'] ?? null,
                    'deleted_at' => null,
                ]
            );
        }
    }
}
