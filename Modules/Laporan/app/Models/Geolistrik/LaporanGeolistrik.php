<?php

namespace Modules\Laporan\Models\Geolistrik;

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

class LaporanGeolistrik extends Model
{
    use HasFactory, HasFotoList, HasNomorTiket, HasPetugasAssignmentScope, SoftDeletes;

    public const PIVOT_PETUGAS_TABLE = 'laporan_geolistrik_petugas';

    public const JENIS_LAPORAN_RIWAYAT = 'geolistrik';

    protected $table = 'laporan_geolistrik';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'id_user',
        'id_desa',
        'deskripsi',
        'alamat_lokasi',
        'lokasi',
        'foto',
        'tanggal_pelaporan',
    ];

    protected $hidden = [
        'lokasi',
        'deleted_at',
    ];

    protected $appends = [
        'nomor_tiket',
        'fotos',
    ];

    protected function casts(): array
    {
        return [
            'foto'              => PgSqlArray::class,
            'tanggal_pelaporan' => 'date:Y-m-d',
            'created_at'        => 'datetime',
            'updated_at'        => 'datetime',
        ];
    }

    // ═══ Auto-generate template ID sebelum insert ══════════════════════════════

    protected static function booted(): void
    {
        static::creating(function (self $laporan): void {
            if (empty($laporan->id)) {
                $laporan->id = KeygenService::generateEntityId(
                    table: 'laporan_geolistrik',
                    prefix: 'GEO',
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



    public function feedbacks()
    {
        return $this->hasMany(FeedbackGeolistrik::class, 'id_laporan_geolistrik', 'id')->orderByDesc('created_at');
    }

    public function latestFeedback()
    {
        return $this->hasOne(FeedbackGeolistrik::class, 'id_laporan_geolistrik', 'id')
            ->latestOfMany('created_at');
    }

    public function surveis()
    {
        return $this->hasMany(SurveiGeolistrik::class, 'id_laporan_geolistrik', 'id')->orderByDesc('tanggal_survei');
    }

    public function latestSurvei()
    {
        return $this->hasOne(SurveiGeolistrik::class, 'id_laporan_geolistrik', 'id')
            ->latestOfMany('tanggal_survei');
    }
}
