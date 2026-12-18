<?php

namespace Modules\Laporan\Models\DropingAir;

use App\Casts\PgSqlArray;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;
use Modules\Laporan\Models\Concerns\HasFotoList;
use Modules\Laporan\Models\Concerns\HasNomorTiket;
use Modules\Laporan\Models\Concerns\HasPetugasAssignmentScope;
use Modules\MasterData\Models\Desa;

class LaporanDropingAir extends Model
{
    use HasFactory, HasFotoList, HasNomorTiket, HasPetugasAssignmentScope, SoftDeletes;

    public const PIVOT_PETUGAS_TABLE = 'laporan_droping_air_petugas';

    public const JENIS_LAPORAN_RIWAYAT = 'droping_air';

    protected $table = 'laporan_droping_air';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'id_user',
        'id_desa',
        'id_status_pengaduan',
        'id_tujuan_droping',
        'deskripsi',
        'alamat_lokasi',
        'volume_air',
        'lokasi',
        'foto',
        'tanggal_pelaporan',
        'waktu_ubah_status',
    ];

    protected $hidden = [
        'lokasi', // binary PostGIS, gunakan accessor lokasi_parsed
        'deleted_at',
    ];

    protected $appends = [
        'nomor_tiket',
        'fotos',
    ];

    protected function casts(): array
    {
        return [
            'foto' => PgSqlArray::class,
            'tanggal_pelaporan' => 'date:Y-m-d',
            'waktu_ubah_status' => 'datetime',
            'volume_air' => 'decimal:2',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    // ═══ Auto-generate template ID sebelum insert ══════════════════════════════

    protected static function booted(): void
    {
        static::creating(function (self $laporan): void {
            if (empty($laporan->id)) {
                $laporan->id = KeygenService::generateEntityId(
                    table: 'laporan_droping_air',
                    prefix: 'DRP',
                    pkColumn: 'id'
                );
            }
        });
    }

    // ═══ Relasi ═════════════════════════════════════════════════════════════════

    public function pelapor()
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }

    public function desa()
    {
        return $this->belongsTo(Desa::class, 'id_desa', 'id');
    }

    public function statusPengaduan()
    {
        return $this->belongsTo(StatusPengaduan::class, 'id_status_pengaduan', 'id');
    }

    public function tujuanDroping()
    {
        return $this->belongsTo(TujuanDropingAir::class, 'id_tujuan_droping', 'id');
    }

    public function feedbacks()
    {
        return $this->hasMany(FeedbackDropingAir::class, 'id_laporan_droping', 'id')->orderByDesc('created_at');
    }

    public function latestFeedback()
    {
        return $this->hasOne(FeedbackDropingAir::class, 'id_laporan_droping', 'id')
            ->latestOfMany('created_at');
    }

    public function surveiLapangan()
    {
        return $this->hasMany(SurveiDropingAir::class, 'id_laporan_droping', 'id')
            ->orderByDesc('tanggal_survei')
            ->orderByDesc('created_at');
    }

    public function latestSurvei()
    {
        return $this->hasOne(SurveiDropingAir::class, 'id_laporan_droping', 'id')
            ->latestOfMany('created_at');
    }

    /**
     * Format array/JSON agar berbentuk flat object tanpa redundansi ID di dalam objek relasi status & tujuan.
     */
    public function toArray(): array
    {
        $attributes = parent::toArray();

        if ($this->relationLoaded('statusPengaduan')) {
            $attributes['status_pengaduan'] = $this->statusPengaduan?->status_pengaduan;
        }

        if ($this->relationLoaded('tujuanDroping')) {
            $attributes['tujuan_droping'] = $this->tujuanDroping?->nama_tujuan;
        }

        return $attributes;
    }
}
