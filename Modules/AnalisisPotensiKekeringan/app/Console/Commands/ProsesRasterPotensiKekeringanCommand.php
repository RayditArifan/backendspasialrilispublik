<?php

namespace Modules\AnalisisPotensiKekeringan\Console\Commands;

use Illuminate\Console\Command;
use Modules\AnalisisPotensiKekeringan\Services\RasterPotensiKekeringanService;
use Throwable;

class ProsesRasterPotensiKekeringanCommand extends Command
{
    protected $signature = 'analisis-kekeringan:proses-raster
        {input? : Path file GeoTIFF input (default: database/data/AnalisisPotensiKekeringan_Jember.tif)}
        {--slug=potensi-kekeringan-jember : Kode unik/slug layer}
        {--name=Analisis Potensi Kekeringan Kabupaten Jember : Nama layer yang ditampilkan}
        {--year=2026 : Tahun analisis}
        {--max-size=1600 : Dimensi maksimal gambar render (px)}';

    protected $description = 'Membaca file GeoTIFF potensi kekeringan, klasifikasi Natural Jenks 3 kelas, render PNG ringan, dan simpan ke database.';

    public function handle(RasterPotensiKekeringanService $service): int
    {
        $inputPath = $this->argument('input') ?: $service->defaultTiffPath();
        $this->info("Memproses raster: {$inputPath}");

        try {
            $record = $service->processAndSaveToDatabase(
                inputPath: $inputPath,
                slug: (string) $this->option('slug'),
                name: (string) $this->option('name'),
                year: (int) $this->option('year'),
                maxSize: (int) $this->option('max-size'),
            );

            $this->info("Selesai! Layer '{$record->kode}' tersimpan ke database (image: {$record->image_path}).");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
