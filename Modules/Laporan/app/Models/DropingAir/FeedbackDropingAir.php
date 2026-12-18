<?php

namespace Modules\Laporan\Models\DropingAir;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Services\KeygenService;
use Modules\Laporan\Models\Concerns\InteractsWithFeedback;

class FeedbackDropingAir extends Model
{
    use InteractsWithFeedback, SoftDeletes;

    protected $table = 'feedback_droping_air';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = KeygenService::generateEntityId(
                    table: 'feedback_droping_air',
                    prefix: 'FBD',
                    pkColumn: 'id'
                );
            }
        });
    }

    protected $fillable = [
        'id',
        'id_laporan_droping',
        'id_validator',
        'jenis_feedback',
        'pesan_feedback',
        'volume_air',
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
            'volume_air' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function laporan()
    {
        return $this->belongsTo(LaporanDropingAir::class, 'id_laporan_droping', 'id');
    }


}
