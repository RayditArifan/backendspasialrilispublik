<?php

namespace Modules\Laporan\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;
use Modules\Laporan\Models\DropingAir\LaporanDropingAir;
use Modules\Laporan\Models\Geolistrik\LaporanGeolistrik;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;

class RiwayatPenugasan extends Model
{
    use SoftDeletes;

    public const JENIS_KEKERINGAN = 'kekeringan';

    public const JENIS_DROPING_AIR = 'droping_air';

    public const JENIS_GEOLISTRIK = 'geolistrik';

    public const SUMBER_FEEDBACK = 'feedback';

    public const SUMBER_TUGASKAN = 'tugaskan';

    public const SUMBER_BACKFILL = 'backfill';

    /**
     * Pemetaan class model laporan ke kode jenis laporan riwayat.
     *
     * @var array<class-string<Model>, string>
     */
    public const JENIS_MAP = [
        LaporanKekeringan::class => self::JENIS_KEKERINGAN,
        LaporanDropingAir::class => self::JENIS_DROPING_AIR,
        LaporanGeolistrik::class => self::JENIS_GEOLISTRIK,
    ];

    protected $table = 'riwayat_penugasan_petugas';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'jenis_laporan',
        'id_laporan',
        'ditugaskan_oleh',
        'sumber',
        'petugas_ids',
        'petugas_snapshot',
        'catatan',
        'created_at',
        'updated_at',
    ];

    protected $hidden = [
        'deleted_at',
        'ditugaskan_oleh',
        'petugas_ids',
    ];

    protected $appends = [
        'nomor_tiket',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $riwayat): void {
            if (empty($riwayat->id)) {
                $riwayat->id = KeygenService::generateEntityId(
                    table: 'riwayat_penugasan_petugas',
                    prefix: 'RWP',
                    pkColumn: 'id'
                );
            }
        });
    }

    protected function casts(): array
    {
        return [
            'petugas_ids' => 'array',
            'petugas_snapshot' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function getNomorTiketAttribute(): ?string
    {
        return $this->attributes['id_laporan'] ?? null;
    }

    public function penugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditugaskan_oleh', 'id');
    }

    /**
     * Filter riwayat penugasan yang menyertakan ID petugas tertentu.
     */
    public function scopeForPetugas(Builder $query, string $petugasId): Builder
    {
        if ($query->getConnection()->getDriverName() === 'pgsql') {
            return $query->whereRaw(
                'petugas_ids @> ?::jsonb',
                [json_encode([$petugasId], JSON_THROW_ON_ERROR)]
            );
        }

        return $query->whereJsonContains('petugas_ids', $petugasId);
    }
}
