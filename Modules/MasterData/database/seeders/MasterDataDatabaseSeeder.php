<?php

namespace Modules\MasterData\Database\Seeders;

use Illuminate\Database\Seeder;

class MasterDataDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            TujuanDropingAirSeeder::class,
            KecamatanSeeder::class,
            DesaSeeder::class,
            // Data katalog inventarisasi embung Kabupaten Jember
            EmbungSeeder::class,
            KatalogDataSeeder::class,
        ]);
    }
}
