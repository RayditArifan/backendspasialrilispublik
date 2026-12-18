<?php

namespace Modules\MasterData\Models;

use App\Services\FileStorageService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class KatalogData extends Model
{
    use SoftDeletes;

    protected $table = 'katalog_data';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'slug',
        'judul',
        'kategori',
        'deskripsi',
        'tipe_geometri',
        'gambar',
        'layer_key',
        'geojson_endpoint',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    public function getGambarUrlAttribute(): ?string
    {
        return $this->resolveGambarUrl(thumbnail: false);
    }

    public function getGambarThumbnailUrlAttribute(): ?string
    {
        return $this->resolveGambarUrl(thumbnail: true);
    }

    protected function resolveGambarUrl(bool $thumbnail): ?string
    {
        if (empty($this->gambar)) {
            return null;
        }

        // Pertahankan path statis frontend seperti /assets/thumbnails/... bila bukan file upload storage
        if (str_starts_with($this->gambar, '/assets/')) {
            return $this->gambar;
        }

        $storage = app(FileStorageService::class);

        return $thumbnail ? $storage->thumbnailUrl($this->gambar) : $storage->url($this->gambar);
    }
}
