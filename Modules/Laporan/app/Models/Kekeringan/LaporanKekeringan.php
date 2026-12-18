<?php

namespace Modules\Laporan\Models\Kekeringan;

use App\Casts\PgSqlArray;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;
use Modules\Laporan\Models\Concerns\HasFotoList;
use Modules\Laporan\Models\Concerns\HasNomorTiket;
use Modules\Laporan\Models\Concerns\HasPetugasAssignmentScope;
use Modules\MasterData\Models\Desa;

class LaporanKekeringan extends Model
{
    use HasFactory, HasFotoList, HasNomorTiket, HasPetugasAssignmentScope, SoftDeletes;

    public const PIVOT_PETUGAS_TABLE = 'laporan_kekeringan_petugas';

    public const JENIS_LAPORAN_RIWAYAT = 'kekeringan';

    protected $table = 'laporan_kekeringan';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'id_user',
        'id_desa',
        'deskripsi',
        'nama_pelapor',
        'kontak_pelapor',
        'tanggal_pelaporan',
        'alamat_lokasi',
        'lokasi',
        'foto',
        'status_berdasarkan_survei',
    ];

    protected $hidden = [
        'lokasi', // binary PostGIS, gunakan accessor lokasi_geojson
        'deleted_at',
        'status_berdasarkan_survei',
    ];

    protected $appends = [
        'nomor_tiket',
        'fotos',
        'status_laporan',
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

    // ═══ Relationships ══════════════════════════════════════════════════════════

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
        return $this->hasMany(FeedbackLaporan::class, 'id_laporan')
            ->orderByDesc('created_at');
    }

    public function latestFeedback()
    {
        return $this->hasOne(FeedbackLaporan::class, 'id_laporan')
            ->latestOfMany('created_at');
    }

    public function surveiLapangan()
    {
        return $this->hasMany(SurveiLapangan::class, 'id_laporan');
    }

    protected static function booted(): void
    {
        // Auto-generate template ID (KKR + YYMM + 5 digit urut, VARCHAR(12)) sebelum insert
        static::creating(function (self $laporan): void {
            if (empty($laporan->id)) {
                $laporan->id = KeygenService::generateEntityId(
                    table: 'laporan_kekeringan',
                    prefix: 'KKR',
                    pkColumn: 'id'
                );
            }
        });

        static::deleting(function (self $laporan): void {
            if ($laporan->isForceDeleting()) {
                foreach ($laporan->surveiLapangan()->withTrashed()->get() as $survei) {
                    $survei->forceDelete();
                }

                foreach ($laporan->feedbacks()->withTrashed()->get() as $feedback) {
                    $feedback->forceDelete();
                }
            } else {
                $now = now();
                $laporan->deleted_at = $now;

                $laporan->surveiLapangan()->update(['deleted_at' => $now]);
                foreach ($laporan->feedbacks()->get() as $feedback) {
                    $feedback->update(['deleted_at' => $now]);
                }
            }
        });

        static::restoring(function (self $laporan): void {
            $threshold = $laporan->deleted_at ? $laporan->deleted_at->copy()->subSeconds(2) : now()->subDay();

            $laporan->surveiLapangan()->onlyTrashed()
                ->where('deleted_at', '>=', $threshold)
                ->restore();

            $feedbacks = $laporan->feedbacks()->onlyTrashed()
                ->where('deleted_at', '>=', $threshold)
                ->get();

            foreach ($feedbacks as $feedback) {
                $feedback->restore();
            }
        });
    }

    // ═══ Helpers ════════════════════════════════════════════════════════════════

    /**
     * Scope laporan kekeringan yang sudah selesai dan disetujui pada tahap keputusan akhir.
     */
    public function scopeSelesaiDiterima(Builder $query): Builder
    {
        return $query
            ->whereDoesntHave('feedbacks', fn (Builder $q) => $q->where('jenis_feedback', 'ditolak'))
            ->whereHas('feedbacks', fn (Builder $q) => $q
                ->where('tahap_feedback', 'keputusan_akhir')
                ->where('jenis_feedback', 'diterima'));
    }

    /**
     * Ekspresi SQL CASE terpusat untuk menghitung status_laporan di level database
     * agar endpoint list & peta spasial tidak perlu memuat seluruh relasi feedbacks/survei ke RAM PHP.
     */
    public static function statusLaporanCaseSql(string $outerAlias = 'laporan_kekeringan'): string
    {
        if (! preg_match('/^[a-z_][a-z0-9_]*$/i', $outerAlias)) {
            throw new \InvalidArgumentException("Alias tabel tidak valid: {$outerAlias}");
        }

        return <<<SQL
            CASE
                WHEN EXISTS (
                    SELECT 1 FROM feedback_laporan fl
                    WHERE fl.id_laporan = {$outerAlias}.id
                      AND fl.jenis_feedback = 'ditolak'
                      AND fl.deleted_at IS NULL
                ) THEN 'ditolak'
                WHEN EXISTS (
                    SELECT 1 FROM feedback_laporan fl
                    WHERE fl.id_laporan = {$outerAlias}.id
                      AND fl.tahap_feedback = 'keputusan_akhir'
                      AND fl.jenis_feedback = 'diterima'
                      AND fl.deleted_at IS NULL
                ) THEN 'diterima'
                WHEN EXISTS (
                    SELECT 1 FROM feedback_laporan fl
                    WHERE fl.id_laporan = {$outerAlias}.id
                      AND fl.tahap_feedback = 'screening_awal'
                      AND fl.jenis_feedback = 'diterima'
                      AND fl.deleted_at IS NULL
                ) AND EXISTS (
                    SELECT 1 FROM survei_lapangan sl
                    WHERE sl.id_laporan = {$outerAlias}.id
                      AND sl.deleted_at IS NULL
                ) THEN 'dalam_survei'
                WHEN EXISTS (
                    SELECT 1 FROM feedback_laporan fl
                    WHERE fl.id_laporan = {$outerAlias}.id
                      AND fl.tahap_feedback = 'screening_awal'
                      AND fl.jenis_feedback = 'diterima'
                      AND fl.deleted_at IS NULL
                ) THEN 'diterima_awal'
                ELSE 'menunggu'
            END
        SQL;
    }

    /**
     * Status laporan terkini berdasarkan histori feedback dan survei.
     * Nilai yang mungkin:
     *  - 'menunggu'           : belum ada feedback sama sekali
     *  - 'diterima_awal'      : lolos screening awal, siap disurvei
     *  - 'ditolak'            : ditolak di tahap screening awal atau keputusan akhir
     *  - 'dalam_survei'       : screening diterima & survei sudah diinput, menunggu keputusan akhir
     *  - 'diterima'           : keputusan akhir diterima
     */
    public function getStatusLaporanAttribute(): string
    {
        // Prioritaskan hasil komputasi SQL (subquery SELECT) agar 0 query tambahan & hemat memori
        if (array_key_exists('status_laporan', $this->attributes) && is_string($this->attributes['status_laporan'])) {
            return $this->attributes['status_laporan'];
        }

        if (! $this->relationLoaded('feedbacks')) {
            Log::warning('LaporanKekeringan::status_laporan diakses tanpa eager-load feedbacks atau subquery SQL.', [
                'id_laporan' => $this->id ?? null,
            ]);
            $this->load('feedbacks:id,id_laporan,tahap_feedback,jenis_feedback');
        }

        $feedbacks = $this->feedbacks;

        if ($feedbacks->isEmpty()) {
            return 'menunggu';
        }

        // Cek jika ada penolakan di tahap manapun
        if ($feedbacks->where('jenis_feedback', 'ditolak')->isNotEmpty()) {
            return 'ditolak';
        }

        // Cek keputusan akhir diterima
        $keputusanAkhir = $feedbacks
            ->where('tahap_feedback', 'keputusan_akhir')
            ->where('jenis_feedback', 'diterima')
            ->last();

        if ($keputusanAkhir) {
            return 'diterima';
        }

        // Cek screening awal diterima
        $screeningDiterima = $feedbacks
            ->where('tahap_feedback', 'screening_awal')
            ->where('jenis_feedback', 'diterima')
            ->isNotEmpty();

        if ($screeningDiterima) {
            if (! $this->relationLoaded('surveiLapangan')) {
                Log::warning('LaporanKekeringan::status_laporan mengakses surveiLapangan tanpa eager-load.', [
                    'id_laporan' => $this->id ?? null,
                ]);
                $this->load('surveiLapangan:id,id_laporan');
            }

            return $this->surveiLapangan->isNotEmpty() ? 'dalam_survei' : 'diterima_awal';
        }

        return 'menunggu';
    }

    /**
     * Backward compatibility: alias untuk $this->status_laporan.
     *
     * @deprecated Gunakan $this->status_laporan
     */
    public function getStatusEfektifAttribute(): string
    {
        return $this->status_laporan;
    }
}
