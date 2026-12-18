<?php

namespace Modules\MasterData\Services;

use App\Services\FileStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Modules\MasterData\Models\KatalogData;
use Modules\MasterData\Repositories\Contracts\KatalogDataRepositoryInterface;

class KatalogDataService
{
    public function __construct(
        protected KatalogDataRepositoryInterface $katalogRepository,
        protected FileStorageService $storageService,
    ) {}

    /**
     * Mengambil daftar dataset katalog melalui Repository Pattern.
     * Mendukung filter opsional: ?kategori= & ?search=
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDaftarKatalog(?string $kategori = null, ?string $search = null): array
    {
        $datasets = $this->katalogRepository->all();

        if (! empty($kategori)) {
            $datasets = array_values(array_filter($datasets, function ($item) use ($kategori) {
                return strcasecmp((string) ($item['kategori'] ?? ''), $kategori) === 0;
            }));
        }

        if (! empty($search)) {
            $keyword = strtolower(trim($search));
            $datasets = array_values(array_filter($datasets, function ($item) use ($keyword) {
                $deskripsi = (string) ($item['deskripsi'] ?? $item['deskripsi_singkat'] ?? '');

                return str_contains(strtolower((string) ($item['judul'] ?? '')), $keyword)
                    || str_contains(strtolower($deskripsi), $keyword)
                    || str_contains(strtolower((string) ($item['slug'] ?? '')), $keyword);
            }));
        }

        return $datasets;
    }

    /**
     * Mengambil satu item katalog berdasarkan ID atau slug.
     */
    public function getDetailKatalog(string $identifier): ?array
    {
        return $this->katalogRepository->findById($identifier)
            ?? $this->katalogRepository->findBySlug($identifier);
    }

    /**
     * Membuat item katalog baru beserta upload gambar WebP (opsional).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createKatalog(array $data, ?UploadedFile $gambar = null): array
    {
        $slug = $this->generateUniqueSlug($data['slug'] ?? $data['judul']);
        $id = $this->generateUniqueId($slug);

        $gambarPath = $gambar
            ? $this->storageService->storeImage($gambar, FileStorageService::DIR_KATALOG)
            : null;

        return $this->katalogRepository->create([
            'id' => $id,
            'slug' => $slug,
            'judul' => $data['judul'],
            'kategori' => $data['kategori'] ?? 'Umum',
            'deskripsi' => $data['deskripsi'],
            'tipe_geometri' => $data['tipe_geometri'] ?? null,
            'gambar' => $gambarPath,
            'layer_key' => $data['layer_key'] ?? $slug,
            'geojson_endpoint' => $data['geojson_endpoint'] ?? null,
        ]);
    }

    /**
     * Memperbarui item katalog dan mengganti gambar lama jika diunggah gambar baru.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    public function updateKatalog(string $identifier, array $data, ?UploadedFile $gambar = null): ?array
    {
        $existing = $this->getDetailKatalog($identifier);
        if (! $existing) {
            return null;
        }

        $attributes = [];
        foreach (['judul', 'kategori', 'deskripsi', 'tipe_geometri', 'layer_key', 'geojson_endpoint'] as $field) {
            if (array_key_exists($field, $data)) {
                $attributes[$field] = $data[$field];
            }
        }

        if (! empty($data['slug'])) {
            $attributes['slug'] = $this->generateUniqueSlug($data['slug'], $existing['id']);
        }

        if ($gambar !== null) {
            $oldPath = $existing['gambar_path'] ?? null;
            $oldStoragePath = (is_string($oldPath) && ! str_starts_with($oldPath, '/assets/'))
                ? $oldPath
                : null;

            $attributes['gambar'] = $this->storageService->replaceFile(
                $oldStoragePath,
                $gambar,
                FileStorageService::DIR_KATALOG
            );
        }

        return $this->katalogRepository->update($existing['id'], $attributes);
    }

    /**
     * Menghapus item katalog (soft delete) dan membersihkan file gambar storage bila ada.
     */
    public function deleteKatalog(string $identifier): bool
    {
        $existing = $this->getDetailKatalog($identifier);
        if (! $existing) {
            return false;
        }

        $deleted = $this->katalogRepository->delete($existing['id']);
        if ($deleted) {
            $oldPath = $existing['gambar_path'] ?? null;
            if (is_string($oldPath) && ! str_starts_with($oldPath, '/assets/')) {
                $this->storageService->deleteFile($oldPath);
            }
        }

        return $deleted;
    }

    /**
     * Reset cache katalog.
     */
    public function flushCache(): void
    {
        $this->katalogRepository->flushCache();
    }

    protected function generateUniqueSlug(string $source, ?string $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'katalog';
        $slug = $base;
        $counter = 2;

        while (
            KatalogData::withTrashed()
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    protected function generateUniqueId(string $slug): string
    {
        $base = 'katalog-'.Str::limit($slug, 45, '');
        $id = $base;
        $counter = 2;

        while (KatalogData::withTrashed()->where('id', $id)->exists()) {
            $id = "{$base}-{$counter}";
            $counter++;
        }

        return $id;
    }
}
