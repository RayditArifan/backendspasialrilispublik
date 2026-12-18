<?php

namespace Modules\Laporan\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\RiwayatPenugasan;

trait HasPetugasAssignmentScope
{
    /**
     * Relasi many-to-many ke seluruh petugas lapangan yang ditugaskan melalui tabel pivot.
     */
    public function timPetugas(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            static::PIVOT_PETUGAS_TABLE,
            'id_laporan',
            'id_petugas'
        )
            ->withTimestamps()
            ->orderByPivot('created_at')
            ->orderBy('users.nama_panjang');
    }

    /**
     * Riwayat seluruh penugasan tim petugas pada laporan ini (urutan terbaru lebih dulu).
     */
    public function riwayatPenugasan(): HasMany
    {
        return $this->hasMany(RiwayatPenugasan::class, 'id_laporan', 'id')
            ->where('jenis_laporan', static::JENIS_LAPORAN_RIWAYAT)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Batasi query agar hanya memuat laporan yang ditugaskan kepada petugas bersangkutan
     * melalui tabel pivot penugasan.
     */
    public function scopeAssignedToPetugas(Builder $query, string $petugasId): Builder
    {
        return $query->whereHas('timPetugas', static function (Builder $petugasQuery) use ($petugasId): void {
            $petugasQuery->where('users.id', $petugasId);
        });
    }

    /**
     * Periksa apakah laporan ini memang ditugaskan kepada petugas bersangkutan.
     */
    public function isAssignedToPetugas(User $petugas): bool
    {
        if ($this->relationLoaded('timPetugas')) {
            return $this->timPetugas->contains('id', $petugas->id);
        }

        return $this->timPetugas()
            ->where('users.id', $petugas->id)
            ->exists();
    }
}
