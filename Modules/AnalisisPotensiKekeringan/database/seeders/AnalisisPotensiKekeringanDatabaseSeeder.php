<?php

namespace Modules\AnalisisPotensiKekeringan\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\AnalisisPotensiKekeringan\Services\RasterPotensiKekeringanService;

class AnalisisPotensiKekeringanDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(RasterPotensiKekeringanService::class)->processAndSaveToDatabase();
    }
}
