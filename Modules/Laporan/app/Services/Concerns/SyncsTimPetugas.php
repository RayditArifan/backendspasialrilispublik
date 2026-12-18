<?php

namespace Modules\Laporan\Services\Concerns;

use Illuminate\Database\Eloquent\Model;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\RiwayatPenugasan;

trait SyncsTimPetugas
{
    /**
     * Sinkronisasi tim petugas pada tabel pivot dan catat riwayat penugasan baru bila tim berubah.
     *
     * @param  array<int, string>  $petugasIds
     */
    protected function syncTimPetugas(
        Model $laporan,
        array $petugasIds,
        User $admin,
        string $sumber = RiwayatPenugasan::SUMBER_TUGASKAN,
        ?string $catatan = null
    ): ?RiwayatPenugasan {
        $uniqueIds = array_values(array_unique($petugasIds));
        $currentIds = $laporan->timPetugas()->pluck('users.id')->all();

        $sortedCurrent = $currentIds;
        $sortedNew = $uniqueIds;
        sort($sortedCurrent);
        sort($sortedNew);

        if ($sortedCurrent === $sortedNew && $laporan->riwayatPenugasan()->exists()) {
            return null;
        }

        $pivotData = [];
        foreach ($uniqueIds as $petugasId) {
            $pivotData[$petugasId] = ['ditugaskan_oleh' => $admin->id];
        }

        $laporan->timPetugas()->sync($pivotData);

        $usersById = User::query()
            ->whereIn('id', $uniqueIds)
            ->get(['id', 'nama_panjang'])
            ->keyBy('id');

        $snapshot = [];
        foreach ($uniqueIds as $petugasId) {
            $petugas = $usersById->get($petugasId);
            $snapshot[] = [
                'id' => $petugasId,
                'nama_panjang' => $petugas?->nama_panjang ?? $petugasId,
            ];
        }

        $jenisLaporan = RiwayatPenugasan::JENIS_MAP[$laporan::class]
            ?? (defined($laporan::class.'::JENIS_LAPORAN_RIWAYAT') ? $laporan::JENIS_LAPORAN_RIWAYAT : 'kekeringan');

        return RiwayatPenugasan::create([
            'jenis_laporan' => $jenisLaporan,
            'id_laporan' => $laporan->id,
            'ditugaskan_oleh' => $admin->id,
            'sumber' => $sumber,
            'petugas_ids' => $uniqueIds,
            'petugas_snapshot' => $snapshot,
            'catatan' => $catatan,
        ]);
    }

    /**
     * Format daftar ringkas nama dan ID petugas untuk pencatatan log audit admin.
     *
     * @param  array<int, string>  $petugasIds
     */
    protected function formatPetugasAuditSummary(array $petugasIds): string
    {
        $users = User::query()
            ->whereIn('id', array_values(array_unique($petugasIds)))
            ->get(['id', 'nama_panjang']);

        return $users
            ->map(static fn (User $u): string => "{$u->nama_panjang} ({$u->id})")
            ->implode(', ');
    }
}
