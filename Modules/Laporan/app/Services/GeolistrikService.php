<?php

namespace Modules\Laporan\Services;

use App\Services\FileStorageService;
use App\Services\WilayahResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Models\LogAktivitasAdmin;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;
use Modules\Laporan\Models\Geolistrik\FeedbackGeolistrik;
use Modules\Laporan\Models\Geolistrik\LaporanGeolistrik;
use Modules\Laporan\Models\Geolistrik\SurveiGeolistrik;
use Modules\Laporan\Models\Geolistrik\TitikMataAir;
use Modules\Laporan\Models\RiwayatPenugasan;
use Modules\Laporan\Services\Concerns\InvalidatesMapCache;
use Modules\Laporan\Services\Concerns\SyncsTimPetugas;

class GeolistrikService
{
    use InvalidatesMapCache, SyncsTimPetugas;

    public function __construct(
        protected FileStorageService $storageService,
        protected WilayahResolver $wilayahResolver,
    ) {}

    public function resolveDesaId(?string $idDesa, ?array $lokasi, ?string $userDesaId): ?string
    {
        if (empty($idDesa) && ! empty($lokasi['coordinates']) && isset($lokasi['coordinates'][0], $lokasi['coordinates'][1])) {
            [$lng, $lat] = $lokasi['coordinates'];
            $wilayah = $this->wilayahResolver->resolve((float) $lat, (float) $lng);
            if ($wilayah) {
                return $wilayah['id_desa'];
            }
        }

        if (empty($idDesa) && ! empty($userDesaId)) {
            return $userDesaId;
        }

        return $idDesa;
    }

    public function buatPermohonan(array $data, User $user, array $uploadedFotos = []): LaporanGeolistrik
    {
        $idDesa = $data['id_desa'];
        $lokasi = $data['lokasi'] ?? null;

        $allFotos = $this->storageService->combineUploadedAndUrls(
            $uploadedFotos,
            FileStorageService::DIR_LAPORAN_GEOLISTRIK,
            $data['foto_url'] ?? []
        );

        if (empty($allFotos)) {
            throw ValidationException::withMessages([
                'foto' => 'Minimal 1 foto lokasi lahan wajib dilampirkan.',
            ]);
        }

        try {
            $laporan = DB::transaction(function () use ($data, $user, $idDesa, $lokasi, $allFotos) {
                $hasCoords = ! empty($lokasi['coordinates']) && isset($lokasi['coordinates'][0], $lokasi['coordinates'][1]);

                $laporan = LaporanGeolistrik::create([
                    'id_user'           => $user->id,
                    'id_desa'           => $idDesa,
                    'deskripsi'         => $data['deskripsi'],
                    'alamat_lokasi'     => $data['alamat_lokasi'] ?? ($user->alamat ?? 'Alamat tidak dispesifikasikan'),
                    'foto'              => $allFotos,
                    'lokasi'            => DB::raw('ST_SetSRID(ST_MakePoint(0, 0), 4326)'),
                    'tanggal_pelaporan' => now()->toDateString(),
                ]);

                if ($hasCoords) {
                    DB::statement(
                        'UPDATE laporan_geolistrik SET lokasi = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?',
                        [(float) $lokasi['coordinates'][0], (float) $lokasi['coordinates'][1], $laporan->id]
                    );
                } else {
                    DB::statement(
                        'UPDATE laporan_geolistrik
                         SET lokasi = COALESCE(
                             (SELECT ST_Centroid(lokasi) FROM desa WHERE id = ? LIMIT 1),
                             ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)
                         )
                         WHERE id = ?',
                        [$idDesa, $laporan->id]
                    );
                }

                return $laporan;
            });
        } catch (\Throwable $e) {
            $this->storageService->deleteMultipleFiles($allFotos);
            throw $e;
        }

        $this->invalidateMapCache();

        return $laporan;
    }

    public function berikanFeedback(
        LaporanGeolistrik $laporan,
        array $data,
        User $admin,
        array $uploadedLampiran = []
    ): FeedbackGeolistrik {
        $feedback = DB::transaction(function () use ($data, $laporan, $admin, $uploadedLampiran) {
            $lampiranList = ! empty($uploadedLampiran)
                ? $this->storageService->storeDocumentAttachments(
                    $uploadedLampiran,
                    FileStorageService::DIR_FEEDBACK_GEOLISTRIK
                )
                : null;

            $feedback = FeedbackGeolistrik::create([
                'id_laporan_geolistrik' => $laporan->id,
                'id_validator'          => $admin->id,
                'jenis_feedback'        => $data['jenis_feedback'],
                'pesan_feedback'        => $data['pesan_feedback'],
                'lampiran'              => $lampiranList,
            ]);

            if ($data['jenis_feedback'] === 'diterima' && ! empty($data['petugas_ids'])) {
                $this->syncTimPetugas(
                    $laporan,
                    $data['petugas_ids'],
                    $admin,
                    RiwayatPenugasan::SUMBER_FEEDBACK
                );
            }

            return $feedback;
        });

        $this->invalidateMapCache();

        return $feedback;
    }

    public function simpanSurvei(
        LaporanGeolistrik $laporan,
        array $data,
        User $petugas,
        ?UploadedFile $dokumentasi = null
    ): SurveiGeolistrik {
        $survei = DB::transaction(function () use ($data, $laporan, $petugas, $dokumentasi) {
            $lockedLaporan = LaporanGeolistrik::lockForUpdate()->findOrFail($laporan->id);

            if ($lockedLaporan->surveis()->exists()) {
                throw ValidationException::withMessages([
                    'id_laporan_geolistrik' => 'Hasil survei geolistrik untuk permohonan ini sudah pernah dikirim oleh petugas lain.',
                ]);
            }

            $dokPath = null;
            if ($dokumentasi) {
                $dokPath = $this->storageService->storeDocument(
                    $dokumentasi,
                    FileStorageService::DIR_SURVEI_GEOLISTRIK
                );
            }

            try {
                $survei = SurveiGeolistrik::create([
                    'id_laporan_geolistrik' => $lockedLaporan->id,
                    'id_petugas'            => $petugas->id,
                    'tanggal_survei'        => $data['tanggal_survei'],
                    'catatan_hasil'         => $data['catatan_hasil'],
                    'dokumentasi'           => $dokPath,
                ]);

                if (! empty($data['titik_mata_air'])) {
                    foreach ($data['titik_mata_air'] as $titik) {
                        $lng = (float) $titik['coordinates'][0];
                        $lat = (float) $titik['coordinates'][1];
                        $fotoScan = $titik['foto_scan'] ?? ($dokPath ?? 'default_scan.webp');

                        $tma = TitikMataAir::create([
                            'id_survei_geolistrik' => $survei->id,
                            'lokasi'               => DB::raw('ST_SetSRID(ST_MakePoint(0, 0), 4326)'),
                            'foto_scan'            => $fotoScan,
                            'keterangan'           => $titik['keterangan'] ?? 'Potensi akuifer air tanah',
                        ]);

                        DB::statement(
                            'UPDATE titik_mata_air SET lokasi = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?',
                            [$lng, $lat, $tma->id]
                        );
                    }
                }

                return $survei;
            } catch (\Throwable $e) {
                if ($dokPath !== null) {
                    $this->storageService->deleteFile($dokPath);
                }
                throw $e;
            }
        });

        $this->invalidateMapCache();

        return $survei;
    }

    /**
     * Menugaskan tim petugas lapangan ke permohonan geolistrik oleh admin (replace via sync).
     *
     * @param  array<int, string>  $petugasIds
     */
    public function tugaskanPetugas(LaporanGeolistrik $laporan, array $petugasIds, User $admin): LaporanGeolistrik
    {
        $assignedLaporan = DB::transaction(function () use ($laporan, $petugasIds, $admin) {
            $lockedLaporan = LaporanGeolistrik::lockForUpdate()->findOrFail($laporan->id);

            $latestFeedback = $lockedLaporan->latestFeedback;
            if ($latestFeedback && $latestFeedback->jenis_feedback === 'ditolak') {
                throw ValidationException::withMessages([
                    'petugas_ids' => 'Penugasan petugas tidak dapat dilakukan pada permohonan yang telah ditolak.',
                ]);
            }

            $uniqueIds = array_values(array_unique($petugasIds));
            $this->syncTimPetugas(
                $lockedLaporan,
                $uniqueIds,
                $admin,
                RiwayatPenugasan::SUMBER_TUGASKAN
            );
            $summaryPetugas = $this->formatPetugasAuditSummary($uniqueIds);

            // Audit log aktivitas admin (atomik di dalam transaksi)
            LogAktivitasAdmin::catat(
                idAdmin: $admin->id,
                aksi: 'tugaskan_petugas_geolistrik',
                detail: "Menugaskan tim petugas ({$summaryPetugas}) ke permohonan geolistrik ID {$lockedLaporan->id}",
                targetIdUser: $uniqueIds[0] ?? null
            );

            return $lockedLaporan;
        });

        $this->invalidateMapCache();

        return $assignedLaporan;
    }
}
