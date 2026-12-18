<?php

namespace Modules\AnalisisPotensiKekeringan\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Modules\AnalisisPotensiKekeringan\Models\AnalisisPotensiKekeringan;
use RuntimeException;

class RasterPotensiKekeringanService
{
    public function defaultTiffPath(): string
    {
        return module_path('AnalisisPotensiKekeringan', 'database/data/AnalisisPotensiKekeringan_Jember.tif');
    }

    /**
     * Memproses file GeoTIFF (Natural Jenks 3 kelas + render PNG transparan ringan)
     * lalu menyimpan hasilnya ke storage publik dan mengembalikan metadata.
     *
     * @return array<string, mixed>
     */
    public function processRaster(
        string $inputPath,
        string $slug = 'potensi-kekeringan-jember',
        string $name = 'Analisis Potensi Kekeringan Kabupaten Jember',
        int $year = 2026,
        int $maxSize = 1600,
    ): array {
        if (! file_exists($inputPath)) {
            throw new RuntimeException("File GeoTIFF tidak ditemukan: {$inputPath}");
        }

        $scriptPath = module_path('AnalisisPotensiKekeringan', 'resources/scripts/process_raster.py');
        $tempDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'analisis_kekeringan_'.uniqid('', true);
        File::ensureDirectoryExists($tempDir);

        $fileBase = str_replace('-', '_', $slug);
        $tempImage = $tempDir.DIRECTORY_SEPARATOR."{$fileBase}.png";
        $tempJson = $tempDir.DIRECTORY_SEPARATOR."{$fileBase}.json";

        try {
            $result = Process::timeout(180)->run([
                'uv',
                'run',
                '--with', 'rasterio',
                '--with', 'numpy',
                '--with', 'pillow',
                '--with', 'jenkspy',
                'python',
                $scriptPath,
                '--input', $inputPath,
                '--output-image', $tempImage,
                '--output-json', $tempJson,
                '--slug', $slug,
                '--name', $name,
                '--year', (string) $year,
                '--max-size', (string) $maxSize,
            ]);

            if ($result->failed()) {
                throw new RuntimeException(
                    'Gagal memproses raster GeoTIFF: '.($result->errorOutput() ?: $result->output())
                );
            }

            $metadata = json_decode((string) file_get_contents($tempJson), true, 512, JSON_THROW_ON_ERROR);
            $imageFilename = $metadata['image_filename'] ?? "{$fileBase}.png";
            $storagePath = "analisis-potensi-kekeringan/{$imageFilename}";

            Storage::disk('public')->put($storagePath, (string) file_get_contents($tempImage));
            $metadata['storage_image_path'] = $storagePath;

            return $metadata;
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    /**
     * Memproses GeoTIFF dan menyimpan/memperbarui metadata + legenda ke database.
     */
    public function processAndSaveToDatabase(
        ?string $inputPath = null,
        string $slug = 'potensi-kekeringan-jember',
        string $name = 'Analisis Potensi Kekeringan Kabupaten Jember',
        int $year = 2026,
        int $maxSize = 1600,
    ): AnalisisPotensiKekeringan {
        $metadata = $this->processRaster($inputPath ?: $this->defaultTiffPath(), $slug, $name, $year, $maxSize);

        return AnalisisPotensiKekeringan::updateOrCreate(
            ['kode' => $metadata['kode']],
            [
                'nama_layer'         => $metadata['nama_layer'],
                'tahun'              => $metadata['tahun'] ?? null,
                'metode_klasifikasi' => $metadata['metode_klasifikasi'] ?? 'Natural Breaks (Jenks)',
                'bounds'             => $metadata['bounds'],
                'image_path'         => $metadata['storage_image_path'],
                'legenda_kelas'      => $metadata['legenda_kelas'],
                'is_active'          => true,
            ]
        );
    }
}
