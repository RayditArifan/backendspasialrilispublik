<?php

namespace Tests\Feature;

use App\Services\FileStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GenerateMediaThumbnailsCommandTest extends TestCase
{
    public function test_command_generates_thumbnails_for_legacy_images_and_skips_pdfs_and_existing(): void
    {
        Storage::fake('public');
        $fileStorage = new FileStorageService('public');

        // 1. Gambar lama tanpa thumbnail (termasuk direktori survei droping air dan katalog)
        $fakeFoto = UploadedFile::fake()->image('legacy_geo.jpg', 900, 600);
        $legacyPath = $fileStorage->storeImage($fakeFoto, FileStorageService::DIR_LAPORAN_GEOLISTRIK, generateThumbnail: false);
        $legacyThumb = $fileStorage->thumbnailPath($legacyPath);
        Storage::disk('public')->assertMissing($legacyThumb);

        $legacyDropingPath = $fileStorage->storeImage(
            UploadedFile::fake()->image('legacy_droping.jpg', 900, 600),
            FileStorageService::DIR_SURVEI_DROPING_AIR,
            generateThumbnail: false
        );
        $legacyDropingThumb = $fileStorage->thumbnailPath($legacyDropingPath);
        Storage::disk('public')->assertMissing($legacyDropingThumb);

        $legacyKatalogPath = $fileStorage->storeImage(
            UploadedFile::fake()->image('legacy_katalog.png', 900, 600),
            FileStorageService::DIR_KATALOG,
            generateThumbnail: false
        );
        $legacyKatalogThumb = $fileStorage->thumbnailPath($legacyKatalogPath);
        Storage::disk('public')->assertMissing($legacyKatalogThumb);

        // 2. Dokumen PDF harus dilewati
        $pdfPath = FileStorageService::DIR_SURVEI_LAPANGAN.'/SurveiLapangan-2026-12-abcde12345.pdf';
        Storage::disk('public')->put($pdfPath, "%PDF-1.4\n%%EOF");

        // Jalankan command backfill pertama
        $this->artisan('media:generate-thumbnails')
            ->assertExitCode(0)
            ->expectsOutputToContain('Selesai: 3 dibuat, 1 dilewati, 0 gagal.');

        Storage::disk('public')->assertExists($legacyThumb);
        Storage::disk('public')->assertExists($legacyDropingThumb);
        Storage::disk('public')->assertExists($legacyKatalogThumb);

        // Jalankan ulang tanpa --force: gambar yang sudah punya thumbnail ikut dilewati
        $this->artisan('media:generate-thumbnails')
            ->assertExitCode(0)
            ->expectsOutputToContain('Selesai: 0 dibuat, 4 dilewati, 0 gagal.');

        // Jalankan ulang dengan --force: gambar diregenerasi, PDF tetap dilewati
        $this->artisan('media:generate-thumbnails', ['--force' => true])
            ->assertExitCode(0)
            ->expectsOutputToContain('Selesai: 3 dibuat, 1 dilewati, 0 gagal.');
    }
}
