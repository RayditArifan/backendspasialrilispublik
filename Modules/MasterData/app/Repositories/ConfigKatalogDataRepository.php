<?php

namespace Modules\MasterData\Repositories;

use Illuminate\Support\Facades\Cache;
use Modules\MasterData\Repositories\Contracts\KatalogDataRepositoryInterface;
use RuntimeException;

class ConfigKatalogDataRepository implements KatalogDataRepositoryInterface
{
    protected const CACHE_KEY = 'katalog:datasets_official';

    protected const CACHE_TTL = 600;

    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            $configPath = module_path('MasterData', 'config/katalog.php');
            if (file_exists($configPath)) {
                $config = require $configPath;

                return $config['datasets'] ?? [];
            }

            return config('katalog.datasets', []);
        });
    }

    public function findById(string $id): ?array
    {
        foreach ($this->all() as $item) {
            if (($item['id'] ?? null) === $id) {
                return $item;
            }
        }

        return null;
    }

    public function findBySlug(string $slug): ?array
    {
        foreach ($this->all() as $item) {
            if (($item['slug'] ?? null) === $slug) {
                return $item;
            }
        }

        return null;
    }

    public function create(array $attributes): array
    {
        throw new RuntimeException('ConfigKatalogDataRepository bersifat read-only.');
    }

    public function update(string $id, array $attributes): ?array
    {
        throw new RuntimeException('ConfigKatalogDataRepository bersifat read-only.');
    }

    public function delete(string $id): bool
    {
        throw new RuntimeException('ConfigKatalogDataRepository bersifat read-only.');
    }

    public function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
