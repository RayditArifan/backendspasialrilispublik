<?php

namespace App\Traits;

use App\Services\FileStorageService;
use Illuminate\Database\Eloquent\SoftDeletes;

trait CleansUpFileOnDelete
{
    /**
     * Otomatis hapus file fisik saat model dihapus.
     */
    public static function bootCleansUpFileOnDelete(): void
    {
        // Untuk model tanpa SoftDeletes, jalankan saat deleted
        static::deleted(function ($model): void {
            $usesSoftDeletes = in_array(SoftDeletes::class, class_uses_recursive($model), true);

            // Jika model menggunakan SoftDeletes, hanya hapus file saat forceDelete
            if ($usesSoftDeletes && ! $model->isForceDeleting()) {
                return;
            }

            $storage = app(FileStorageService::class);
            $fields = $model->getFileFieldsToCleanUp();

            foreach ($fields as $field) {
                $path = $model->getAttribute($field);
                if (! empty($path) && is_string($path)) {
                    $storage->deleteFile($path);
                }
            }
        });
    }

    /**
     * Daftar nama kolom yang berisi path file yang harus dihapus.
     * Dapat dioverride di masing-masing model.
     *
     * @return array<string>
     */
    public function getFileFieldsToCleanUp(): array
    {
        return property_exists($this, 'fileFields') ? $this->fileFields : [];
    }
}
