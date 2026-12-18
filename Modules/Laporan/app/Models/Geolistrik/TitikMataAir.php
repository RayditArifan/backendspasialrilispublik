<?php

namespace Modules\Laporan\Models\Geolistrik;

use App\Traits\CleansUpFileOnDelete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Services\KeygenService;

class TitikMataAir extends Model
{
    use CleansUpFileOnDelete, SoftDeletes;

    protected $table = 'titik_mata_air';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = KeygenService::generateEntityId(
                    table: 'titik_mata_air',
                    prefix: 'TMA',
                    pkColumn: 'id'
                );
            }
        });
    }

    protected array $fileFields = ['foto_scan'];

    protected $fillable = [
        'id_survei_geolistrik',
        'lokasi',
        'foto_scan',
        'keterangan',
    ];

    protected $hidden = [
        'lokasi',
        'deleted_at',
    ];

    protected $appends = [
        'foto_scan_url',
        'foto_scan_thumbnail_url',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function getFotoScanUrlAttribute(): ?string
    {
        return app(\App\Services\FileStorageService::class)->url($this->foto_scan);
    }

    public function getFotoScanThumbnailUrlAttribute(): ?string
    {
        return app(\App\Services\FileStorageService::class)->thumbnailUrl($this->foto_scan);
    }

    public function surveiGeolistrik()
    {
        return $this->belongsTo(SurveiGeolistrik::class, 'id_survei_geolistrik', 'id');
    }
}
