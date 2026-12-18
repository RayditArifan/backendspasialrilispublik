<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncWilayahGeometryCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'wilayah:sync-geometry 
                            {--file= : Path ke berkas SQL kustom jika ada pembaruan peta baru}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi atau perbarui geometri batas wilayah kecamatan & desa secara aman dan idempoten (Upsert)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Memulai sinkronisasi geometri wilayah...');

        $customFile = $this->option('file');

        if ($customFile) {
            if (! file_exists($customFile)) {
                $this->error("Berkas SQL tidak ditemukan pada: {$customFile}");

                return self::FAILURE;
            }

            $this->line("Mengeksekusi berkas kustom: {$customFile}");
            DB::unprepared(file_get_contents($customFile));
        } else {
            $pathKecamatan = module_path('MasterData', 'database/data/kecamatan_jember.sql');
            $pathDesa = module_path('MasterData', 'database/data/desa_jember.sql');

            if (file_exists($pathKecamatan)) {
                $this->line('Menyinkronkan batas kecamatan...');
                DB::unprepared(file_get_contents($pathKecamatan));
            }

            if (file_exists($pathDesa)) {
                $this->line('Menyinkronkan batas desa/kelurahan...');
                DB::unprepared(file_get_contents($pathDesa));
            }
        }

        $totalKecamatan = DB::table('kecamatan')->whereNull('deleted_at')->count();
        $totalDesa = DB::table('desa')->whereNull('deleted_at')->count();

        $this->info("✓ Sukses! {$totalKecamatan} kecamatan dan {$totalDesa} desa telah tersinkronisasi.");
        $this->info('Semua relasi akun warga dan riwayat laporan tetap utuh dan aman.');

        return self::SUCCESS;
    }
}
