<?php

namespace Modules\MasterData\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Laporan\Models\DropingAir\TujuanDropingAir;
use RuntimeException;

class TujuanDropingAirSeeder extends Seeder
{
    /**
     * Menyemai master data tujuan droping air (TDA01 - TDA04) secara idempoten.
     */
    public function run(): void
    {
        if (! Schema::hasTable('tujuan_droping_air')) {
            throw new RuntimeException(
                'Tabel "tujuan_droping_air" belum ada. Jalankan "php artisan migrate" terlebih dahulu.'
            );
        }

        $now = now();

        DB::table('tujuan_droping_air')->upsert([
            [
                'id' => TujuanDropingAir::RUMAH_TANGGA,
                'nama_tujuan' => 'Kebutuhan Rumah Tangga',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => TujuanDropingAir::KEBUN_PERTANIAN,
                'nama_tujuan' => 'Kebun / Pertanian',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => TujuanDropingAir::LAINNYA,
                'nama_tujuan' => 'Lainnya',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => TujuanDropingAir::PETERNAKAN,
                'nama_tujuan' => 'Peternakan',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['id'], ['nama_tujuan', 'updated_at']);

        Cache::forget('master:tujuan-droping');
    }
}
