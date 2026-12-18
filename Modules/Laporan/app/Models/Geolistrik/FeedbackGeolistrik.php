<?php

namespace Modules\Laporan\Models\Geolistrik;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Services\KeygenService;
use Modules\Laporan\Models\Concerns\InteractsWithFeedback;

class FeedbackGeolistrik extends Model
{
    use InteractsWithFeedback, SoftDeletes;

    protected $table = 'feedback_geolistrik';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = KeygenService::generateEntityId(
                    table: 'feedback_geolistrik',
                    prefix: 'FBG',
                    pkColumn: 'id'
                );
            }
        });
    }

    protected $fillable = [
        'id_laporan_geolistrik',
        'id_validator',
        'jenis_feedback',
        'pesan_feedback',
        'lampiran',
    ];

    protected $hidden = [
        'deleted_at',
    ];

    protected $appends = [
        'waktu_feedback',
    ];

    protected function casts(): array
    {
        return [
            'lampiran'   => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function laporan()
    {
        return $this->belongsTo(LaporanGeolistrik::class, 'id_laporan_geolistrik', 'id');
    }


}
