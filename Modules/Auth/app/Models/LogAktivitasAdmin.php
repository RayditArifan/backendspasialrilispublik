<?php

namespace Modules\Auth\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Services\KeygenService;

class LogAktivitasAdmin extends Model
{
    use SoftDeletes;

    protected $table = 'log_aktivitas_admin';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = KeygenService::generateEntityId(
                    table: 'log_aktivitas_admin',
                    prefix: 'LOG',
                    pkColumn: 'id',
                    daily: true,
                    seqDigits: 6
                );
            }
        });
    }

    protected $fillable = [
        'id_admin',
        'target_id_user',
        'aksi',
        'detail',
        'ip_address',
    ];

    protected $appends = [
        'waktu',
    ];

    public function getWaktuAttribute()
    {
        return $this->created_at;
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function admin()
    {
        return $this->belongsTo(User::class, 'id_admin', 'id');
    }

    public function targetUser()
    {
        return $this->belongsTo(User::class, 'target_id_user', 'id');
    }

    /**
     * Helper cepat untuk mencatat aktivitas log admin
     */
    public static function catat(
        string $idAdmin,
        string $aksi,
        ?string $detail = null,
        ?string $targetIdUser = null,
        ?string $ipAddress = null
    ): self {
        return self::create([
            'id_admin' => $idAdmin,
            'aksi' => $aksi,
            'detail' => $detail,
            'target_id_user' => $targetIdUser,
            'ip_address' => $ipAddress ?? request()?->ip(),
        ]);
    }
}
