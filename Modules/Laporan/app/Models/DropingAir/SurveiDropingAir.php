<?php

namespace Modules\Laporan\Models\DropingAir;

use App\Services\FileStorageService;
use App\Traits\CleansUpFileOnDelete;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;

class SurveiDropingAir extends Model
{
    use CleansUpFileOnDelete, HasFactory, SoftDeletes;

    protected $table = 'survei_droping_air';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->id)) {
                $model->id = KeygenService::generateEntityId(
                    table: 'survei_droping_air',
                    prefix: 'SDA',
                    pkColumn: 'id'
                );
            }
        });
    }

    protected array $fileFields = ['dokumentasi'];

    protected $fillable = [
        'id_laporan_droping',
        'id_petugas',
        'tanggal_survei',
        'kondisi_lapangan',
        'hasil_survei',
        'rekomendasi_volume_air',
        'rekomendasi',
        'dokumentasi',
    ];

    protected $hidden = [
        'lokasi',
        'deleted_at',
    ];

    protected $appends = [
        'dokumentasi_url',
        'dokumentasi_thumbnail_url',
    ];

    /**
     * Hanya sertakan appended accessor saat kolom sumbernya ikut di-select.
     *
     * @return array<int, string>
     */
    protected function getArrayableAppends(): array
    {
        $appends = parent::getArrayableAppends();

        foreach (['dokumentasi_url', 'dokumentasi_thumbnail_url'] as $appendKey) {
            if (! array_key_exists('dokumentasi', $this->attributes)) {
                $idx = array_search($appendKey, $appends, true);
                if ($idx !== false) {
                    unset($appends[$idx]);
                }
            }
        }

        return array_values($appends);
    }

    protected function casts(): array
    {
        return [
            'tanggal_survei' => 'date:Y-m-d',
            'rekomendasi_volume_air' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function getDokumentasiUrlAttribute(): ?string
    {
        return app(FileStorageService::class)->url($this->dokumentasi);
    }

    public function getDokumentasiThumbnailUrlAttribute(): ?string
    {
        return app(FileStorageService::class)->thumbnailUrl($this->dokumentasi);
    }

    public function laporan()
    {
        return $this->belongsTo(LaporanDropingAir::class, 'id_laporan_droping', 'id');
    }

    public function petugas()
    {
        return $this->belongsTo(User::class, 'id_petugas', 'id');
    }
}
