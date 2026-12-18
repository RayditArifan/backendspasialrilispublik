<?php

namespace Modules\MasterData\Repositories;

use Illuminate\Support\Facades\Cache;
use Modules\MasterData\Models\KatalogData;
use Modules\MasterData\Repositories\Contracts\KatalogDataRepositoryInterface;

class EloquentKatalogDataRepository implements KatalogDataRepositoryInterface
{
    protected const CACHE_KEY = 'katalog:datasets_official';

    protected const CACHE_TTL = 600;

    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function (): array {
            return KatalogData::query()
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->map(fn (KatalogData $item): array => $this->toPayload($item))
                ->all();
        });
    }

    public function findById(string $id): ?array
    {
        $item = KatalogData::query()->find($id);

        return $item ? $this->toPayload($item) : null;
    }

    public function findBySlug(string $slug): ?array
    {
        $item = KatalogData::query()->where('slug', $slug)->first();

        return $item ? $this->toPayload($item) : null;
    }

    public function create(array $attributes): array
    {
        $item = KatalogData::query()->create($attributes);
        $this->flushCache();

        return $this->toPayload($item);
    }

    public function update(string $id, array $attributes): ?array
    {
        $item = KatalogData::query()->find($id);
        if (! $item) {
            return null;
        }

        $item->fill($attributes)->save();
        $this->flushCache();

        return $this->toPayload($item->fresh());
    }

    public function delete(string $id): bool
    {
        $item = KatalogData::query()->find($id);
        if (! $item) {
            return false;
        }

        $deleted = (bool) $item->delete();
        $this->flushCache();

        return $deleted;
    }

    public function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, mixed>
     */
    protected function toPayload(KatalogData $item): array
    {
        $gambarUrl = $item->gambar_url;
        $thumbnailUrl = $item->gambar_thumbnail_url ?? $gambarUrl;

        return [
            'id' => $item->id,
            'slug' => $item->slug,
            'judul' => $item->judul,
            'kategori' => $item->kategori,
            'deskripsi' => $item->deskripsi,
            'deskripsi_singkat' => $item->deskripsi,
            'tipe_geometri' => $item->tipe_geometri,
            'gambar' => $gambarUrl,
            'gambar_path' => $item->gambar,
            'thumbnail_url' => $thumbnailUrl,
            'layer_key' => $item->layer_key,
            'geojson_endpoint' => $item->geojson_endpoint,
            'created_at' => $item->created_at?->toIso8601String(),
            'updated_at' => $item->updated_at?->toIso8601String(),
        ];
    }
}
