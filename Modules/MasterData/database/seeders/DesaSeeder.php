<?php

namespace Modules\MasterData\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\MasterData\Support\KodePum;
use RuntimeException;

class DesaSeeder extends Seeder
{
    /**
     * Menyemai 248 desa/kelurahan Kabupaten Jember (22 kelurahan + 226 desa)
     * beserta poligon batasnya dari desa_jember.sql.
     *
     * Kolom "id" diisi kode PUM desa (kdepum, mis. "35.09.08.2004"); "id_kecamatan"
     * diambil dari 8 karakter pertama kode tersebut. Penyemaian ulang idempoten
     * (ON CONFLICT DO UPDATE), kecuali baris tanpa kode PUM yang id-nya acak.
     *
     * Harus dijalankan setelah KecamatanSeeder.
     */
    public function run(): void
    {
        if (! Schema::hasTable('desa')) {
            throw new RuntimeException(
                'Tabel "desa" belum ada. Jalankan "php artisan migrate" terlebih dahulu.'
            );
        }

        if (! Schema::hasTable('kecamatan') || DB::table('kecamatan')->whereNull('deleted_at')->doesntExist()) {
            throw new RuntimeException(
                'Tabel "kecamatan" masih kosong. Jalankan KecamatanSeeder terlebih dahulu '
                .'(php artisan db:seed --class="Modules\\MasterData\\Database\\Seeders\\KecamatanSeeder").'
            );
        }

        $path = module_path('MasterData', 'database/data/desa_jember.sql');

        if (! is_file($path)) {
            throw new RuntimeException("Berkas data desa tidak ditemukan: {$path}");
        }

        DB::unprepared(file_get_contents($path));

        $aktif = DB::table('desa')->whereNull('deleted_at');
        $total = (clone $aktif)->count();
        $berpum = (clone $aktif)->where('id', 'like', KodePum::AWALAN_JEMBER.'%')->count();

        $this->command?->info(sprintf(
            'Desa/kelurahan Jember: %d baris tersedia, %d memakai kode PUM (kdepum).',
            $total,
            $berpum
        ));
    }
}
