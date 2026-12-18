<?php

namespace App\Console\Commands;

use App\Services\FileStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Modules\MasterData\Http\Controllers\WebGIS\PetaSpasialController;
use Modules\MasterData\Repositories\Contracts\KatalogDataRepositoryInterface;

class GenerateMediaThumbnailsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'media:generate-thumbnails
                            {--force : Regenerasi thumbnail meskipun file thumbnail sudah ada}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate thumbnail WebP untuk foto laporan, survei, dan titik mata air yang sudah tersimpan';

    /**
     * Execute the console command.
     */
    public function handle(FileStorageService $fileStorage): int
    {
        $force = (bool) $this->option('force');
        $diskName = $fileStorage->getDisk();
        $disk = Storage::disk($diskName);

        $directories = [
            FileStorageService::DIR_LAPORAN_KEKERINGAN,
            FileStorageService::DIR_LAPORAN_DROPING_AIR,
            FileStorageService::DIR_LAPORAN_GEOLISTRIK,
            FileStorageService::DIR_SURVEI_LAPANGAN,
            FileStorageService::DIR_SURVEI_DROPING_AIR,
            FileStorageService::DIR_SURVEI_GEOLISTRIK,
            FileStorageService::DIR_TITIK_MATA_AIR,
            FileStorageService::DIR_KATALOG,
        ];

        $this->info("Memindai media pada disk '{$diskName}'...");

        $generated = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($directories as $directory) {
            if (! $disk->exists($directory)) {
                continue;
            }

            foreach ($disk->allFiles($directory) as $filePath) {
                $normalized = str_replace('\\', '/', $filePath);

                // Lewati file yang memang sudah berada di dalam subfolder thumbs/
                if (str_contains($normalized, '/'.FileStorageService::THUMBNAIL_DIR.'/')) {
                    continue;
                }

                $thumbPath = $fileStorage->thumbnailPath($normalized);
                if ($thumbPath === null) {
                    $skipped++;
                    continue;
                }

                if (! $force && $disk->exists($thumbPath)) {
                    $skipped++;
                    continue;
                }

                if ($fileStorage->generateThumbnailFromExisting($normalized, $force)) {
                    $generated++;
                } else {
                    $failed++;
                    $this->warn("Gagal membuat thumbnail untuk: {$normalized}");
                }
            }
        }

        if ($generated > 0) {
            PetaSpasialController::invalidateCache();
            app(KatalogDataRepositoryInterface::class)->flushCache();
        }

        $this->info("Selesai: {$generated} dibuat, {$skipped} dilewati, {$failed} gagal.");

        return self::SUCCESS;
    }
}
