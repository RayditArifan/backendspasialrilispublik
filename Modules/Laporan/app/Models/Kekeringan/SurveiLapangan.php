<?php

namespace Modules\Laporan\Models\Kekeringan;

use App\Traits\CleansUpFileOnDelete;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;

class SurveiLapangan extends Model
{
    use CleansUpFileOnDelete, HasFactory, SoftDeletes;

    protected $table = 'survei_lapangan';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = KeygenService::generateEntityId(
                    table: 'survei_lapangan',
                    prefix: 'SLK',
                    pkColumn: 'id'
                );
            }
        });
    }

    protected array $fileFields = ['dokumentasi'];

    protected $fillable = [
        'id_laporan',
        'id_petugas',
        'tanggal_survei',
        'kondisi_kekeringan',
        'hasil_survei',
        'rekomendasi',
        'dokumentasi',
        // 'lokasi' diisi via raw SQL PostGIS
    ];

    protected $hidden = [
        'lokasi', // binary PostGIS, gunakan accessor
        'deleted_at',
    ];

    protected $appends = [
        'dokumentasi_url',
        'dokumentasi_thumbnail_url',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_survei' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function getDokumentasiUrlAttribute(): ?string
    {
        return app(\App\Services\FileStorageService::class)->url($this->dokumentasi);
    }

    public function getDokumentasiThumbnailUrlAttribute(): ?string
    {
        return app(\App\Services\FileStorageService::class)->thumbnailUrl($this->dokumentasi);
    }

    // ─── Relationships ─────────────────────────────────────

    public function laporan()
    {
        return $this->belongsTo(LaporanKekeringan::class, 'id_laporan');
    }

    public function petugas()
    {
        return $this->belongsTo(User::class, 'id_petugas', 'id');
    }
}
