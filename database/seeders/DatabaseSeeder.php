<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\AnalisisPotensiKekeringan\Database\Seeders\AnalisisPotensiKekeringanDatabaseSeeder;
use Modules\Auth\Database\Seeders\AuthDatabaseSeeder;
use Modules\Auth\Database\Seeders\DummyUserSeeder;
use Modules\Auth\Database\Seeders\SuperAdminSeeder;
use Modules\Laporan\Database\Seeders\LaporanDummyDataSeeder;
use Modules\MasterData\Database\Seeders\MasterDataDatabaseSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            AuthDatabaseSeeder::class,
            MasterDataDatabaseSeeder::class,
            // Seeder user dijalankan setelah MasterData agar id_desa akun dummy
            // bisa di-resolve dari tabel desa yang sudah terisi.
            SuperAdminSeeder::class,
            DummyUserSeeder::class,
            // Seeder data dummy laporan Sprint 1 & 2 dijalankan terakhir
            // karena membutuhkan akun pengguna yang sudah ada.
            LaporanDummyDataSeeder::class,
            // Seeder layer raster analisis potensi kekeringan (Natural Jenks 3 kelas)
            AnalisisPotensiKekeringanDatabaseSeeder::class,
        ]);
    }
}
