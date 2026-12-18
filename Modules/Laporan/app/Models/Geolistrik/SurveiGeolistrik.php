<?php

namespace Modules\Laporan\Models\Geolistrik;

use App\Traits\CleansUpFileOnDelete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;

class SurveiGeolistrik extends Model
{
    use CleansUpFileOnDelete, SoftDeletes;

    protected array $fileFields = ['dokumentasi'];

    protected $table = 'survei_geolistrik';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = KeygenService::generateEntityId(
                    table: 'survei_geolistrik',
                    prefix: 'SVG',
                    pkColumn: 'id'
                );
            }
        });
    }

    protected $fillable = [
        'id_laporan_geolistrik',
        'id_petugas',
        'tanggal_survei',
        'catatan_hasil',
        'dokumentasi',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    protected $appends = [
        'waktu_input',
        'dokumentasi_url',
        'dokumentasi_thumbnail_url',
    ];

    /**
     * Hanya sertakan appended accessor saat kolom sumbernya ikut di-select.
     *
     * @return array<string, string>
     */
    protected function getArrayableAppends(): array
    {
        $appends = parent::getArrayableAppends();

        $requiredColumnMap = [
            'waktu_input'               => 'created_at',
            'dokumentasi_url'           => 'dokumentasi',
            'dokumentasi_thumbnail_url' => 'dokumentasi',
        ];

        foreach ($requiredColumnMap as $appendKey => $column) {
            if (! array_key_exists($column, $this->attributes)) {
                unset($appends[$appendKey]);
            }
        }

        return $appends;
    }

    public function getWaktuInputAttribute()
    {
        return $this->created_at;
    }

    public function getDokumentasiUrlAttribute(): ?string
    {
        return app(\App\Services\FileStorageService::class)->url($this->dokumentasi);
    }

    public function getDokumentasiThumbnailUrlAttribute(): ?string
    {
        return app(\App\Services\FileStorageService::class)->thumbnailUrl($this->dokumentasi);
    }

    protected function casts(): array
    {
        return [
            'tanggal_survei' => 'date',
            'created_at'     => 'datetime',
            'updated_at'     => 'datetime',
        ];
    }

    public function laporan()
    {
        return $this->belongsTo(LaporanGeolistrik::class, 'id_laporan_geolistrik', 'id');
    }

    public function petugas()
    {
        return $this->belongsTo(User::class, 'id_petugas', 'id');
    }

    public function titikMataAir()
    {
        return $this->hasMany(TitikMataAir::class, 'id_survei_geolistrik', 'id');
    }
}
