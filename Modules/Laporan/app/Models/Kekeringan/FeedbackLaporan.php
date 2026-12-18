<?php

namespace Modules\Laporan\Models\Kekeringan;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Services\KeygenService;
use Modules\Laporan\Models\Concerns\InteractsWithFeedback;

class FeedbackLaporan extends Model
{
    use InteractsWithFeedback, SoftDeletes;

    protected $table = 'feedback_laporan';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id_laporan',
        'id_validator',
        'tahap_feedback',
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
        return $this->belongsTo(LaporanKekeringan::class, 'id_laporan');
    }



    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = KeygenService::generateEntityId(
                    table: 'feedback_laporan',
                    prefix: 'FBK',
                    pkColumn: 'id'
                );
            }
        });
    }
}
