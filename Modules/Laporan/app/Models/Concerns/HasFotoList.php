<?php

namespace Modules\Laporan\Models\Concerns;

use App\Services\FileStorageService;

trait HasFotoList
{
    /**
     * Jembatan backward-compatibility untuk Frontend:
     * Menghasilkan struktur array object [{"url_foto": "...", "url_thumbnail": "..."}]
     * agar kompatibel dengan kode lama sekaligus menyediakan versi thumbnail ringan.
     *
     * @return array<int, array{url_foto: string, url_thumbnail: string}>
     */
    public function getFotosAttribute(): array
    {
        $fotoList = $this->foto ?? [];
        if (is_string($fotoList)) {
            $decoded = json_decode($fotoList, true);
            $fotoList = is_array($decoded) ? $decoded : [$fotoList];
        }

        $storage = app(FileStorageService::class);

        return array_values(array_filter(array_map(
            function ($path) use ($storage): ?array {
                $cleanPath = is_string($path) ? $path : null;
                $url = $storage->url($cleanPath);
                if (! $url) {
                    return null;
                }

                return [
                    'url_foto'      => $url,
                    'url_thumbnail' => $storage->thumbnailUrl($cleanPath) ?? $url,
                ];
            },
            (array) $fotoList
        )));
    }
}

