<?php

namespace Modules\MasterData\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\MasterData\Support\KodePum;
use RuntimeException;

class KecamatanSeeder extends Seeder
{
    /**
     * Menyemai 31 kecamatan Kabupaten Jember beserta poligon batasnya
     * dari kecamatan_jember.sql.
     *
     * Kolom "id" berisi kode PUM kecamatan (kdcpum, mis. "35.09.08").
     * Penyemaian ulang idempoten (ON CONFLICT DO UPDATE), kecuali baris
     * tanpa kode PUM yang id-nya acak (bertambah setiap kali disemai).
     *
     * Harus dijalankan sebelum DesaSeeder.
     */
    public function run(): void
    {
        if (! Schema::hasTable('kecamatan')) {
            throw new RuntimeException(
                'Tabel "kecamatan" belum ada. Jalankan "php artisan migrate" terlebih dahulu.'
            );
        }

        $path = module_path('MasterData', 'database/data/kecamatan_jember.sql');

        if (! is_file($path)) {
            throw new RuntimeException("Berkas data kecamatan tidak ditemukan: {$path}");
        }

        DB::unprepared(file_get_contents($path));

        $aktif = DB::table('kecamatan')->whereNull('deleted_at');
        $total = (clone $aktif)->count();
        $berpum = (clone $aktif)->where('id', 'like', KodePum::AWALAN_JEMBER.'%')->count();

        $this->command?->info(sprintf(
            'Kecamatan Jember: %d baris tersedia, %d memakai kode PUM (kdcpum).',
            $total,
            $berpum
        ));
    }
}
