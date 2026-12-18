<?php

namespace Modules\MasterData\Repositories\Contracts;

interface KatalogDataRepositoryInterface
{
    /**
     * Mengambil seluruh daftar dataset katalog.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array;

    /**
     * Mengambil satu item katalog berdasarkan ID.
     *
     * @return array<string, mixed>|null
     */
    public function findById(string $id): ?array;

    /**
     * Mengambil satu item katalog berdasarkan slug.
     *
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array;

    /**
     * Menyimpan item katalog baru.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public function create(array $attributes): array;

    /**
     * Memperbarui item katalog berdasarkan ID.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>|null
     */
    public function update(string $id, array $attributes): ?array;

    /**
     * Menghapus item katalog (soft delete) berdasarkan ID.
     */
    public function delete(string $id): bool;

    /**
     * Menghapus cache daftar katalog.
     */
    public function flushCache(): void;
}
