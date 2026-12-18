<?php

namespace Modules\Auth\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AuthDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('role')->upsert([
            ['id' => 'adm',  'nama_role' => 'Admin'],
            ['id' => 'wrg',  'nama_role' => 'Warga'],
            ['id' => 'ptg',  'nama_role' => 'Petugas Lapangan'],
            ['id' => 'sadm', 'nama_role' => 'Super Admin'],
        ], ['id'], ['nama_role']);
    }
}
