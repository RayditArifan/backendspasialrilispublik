<?php

namespace Modules\Laporan\Services;

use App\Services\FileStorageService;
use App\Services\WilayahResolver;
use App\Support\CreatedAtYearFilter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Models\LogAktivitasAdmin;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\DropingAir\FeedbackDropingAir;
use Modules\Laporan\Models\DropingAir\LaporanDropingAir;
use Modules\Laporan\Models\DropingAir\StatusPengaduan;
use Modules\Laporan\Models\DropingAir\SurveiDropingAir;
use Modules\Laporan\Models\RiwayatPenugasan;
use Modules\Laporan\Services\Concerns\InvalidatesMapCache;
use Modules\Laporan\Services\Concerns\SyncsTimPetugas;
use Modules\MasterData\Http\Controllers\WebGIS\PetaSpasialController;

class DropingAirService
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

    public function buatPermohonan(array $data, User $user, array $uploadedFotos = []): LaporanDropingAir
    {
        $idDesa = $data['id_desa'];
        $lokasi = $data['lokasi'] ?? null;

        $allFotos = $this->storageService->combineUploadedAndUrls(
            $uploadedFotos,
            FileStorageService::DIR_LAPORAN_DROPING_AIR,
            $data['foto_url'] ?? []
        );

        if (empty($allFotos)) {
            throw ValidationException::withMessages([
                'foto' => 'Minimal 1 foto kondisi lapangan wajib dilampirkan.',
            ]);
        }

        try {
            $laporan = DB::transaction(function () use ($data, $user, $idDesa, $lokasi, $allFotos) {
                $hasCoords = ! empty($lokasi['coordinates']) && isset($lokasi['coordinates'][0], $lokasi['coordinates'][1]);

                $laporan = LaporanDropingAir::create([
                    'id_user' => $user->id,
                    'id_desa' => $idDesa,
                    'id_status_pengaduan' => StatusPengaduan::MENUNGGU,
                    'id_tujuan_droping' => $data['id_tujuan_droping'],
                    'deskripsi' => $data['deskripsi'],
                    'alamat_lokasi' => $data['alamat_lokasi'] ?? ($user->alamat ?? 'Alamat tidak dispesifikasikan'),
                    'volume_air' => $data['volume_air'],
                    'foto' => $allFotos,
                    'lokasi' => DB::raw('ST_SetSRID(ST_MakePoint(0, 0), 4326)'),
                    'tanggal_pelaporan' => now()->toDateString(),
                ]);

                if ($hasCoords) {
                    DB::statement(
                        'UPDATE laporan_droping_air SET lokasi = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?',
                        [(float) $lokasi['coordinates'][0], (float) $lokasi['coordinates'][1], $laporan->id]
                    );
                } else {
                    DB::statement(
                        'UPDATE laporan_droping_air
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
        LaporanDropingAir $laporan,
        array $data,
        User $admin,
        array $uploadedLampiran = []
    ): array {
        $result = DB::transaction(function () use ($data, $laporan, $admin, $uploadedLampiran) {
            $lockedLaporan = LaporanDropingAir::lockForUpdate()->findOrFail($laporan->id);

            if (in_array($lockedLaporan->id_status_pengaduan, [StatusPengaduan::SELESAI, StatusPengaduan::DITOLAK], true)) {
                throw ValidationException::withMessages([
                    'jenis_feedback' => 'Permohonan droping air yang sudah selesai atau ditolak tidak dapat diverifikasi ulang.',
                ]);
            }

            $statusBaru = match ($data['jenis_feedback']) {
                'diterima' => StatusPengaduan::PROSES,
                'selesai' => StatusPengaduan::SELESAI,
                'ditolak' => StatusPengaduan::DITOLAK,
                default => StatusPengaduan::PROSES,
            };

            $lockedLaporan->id_status_pengaduan = $statusBaru;
            $lockedLaporan->waktu_ubah_status = now();
            $lockedLaporan->save();

            $lampiranList = ! empty($uploadedLampiran)
                ? $this->storageService->storeDocumentAttachments(
                    $uploadedLampiran,
                    FileStorageService::DIR_FEEDBACK_DROPING_AIR
                )
                : null;

            $rekomendasiVolumeSurvei = null;
            if ($data['jenis_feedback'] === 'selesai' && ! isset($data['volume_air'])) {
                $rekomendasiVolumeSurvei = SurveiDropingAir::query()
                    ->where('id_laporan_droping', $lockedLaporan->id)
                    ->orderByDesc('created_at')
                    ->value('rekomendasi_volume_air');
            }

            $volumeDisetujui = $data['volume_air']
                ?? $rekomendasiVolumeSurvei
                ?? $lockedLaporan->volume_air;

            $feedback = FeedbackDropingAir::create([
                'id_laporan_droping' => $lockedLaporan->id,
                'id_validator' => $admin->id,
                'jenis_feedback' => $data['jenis_feedback'],
                'pesan_feedback' => $data['pesan_feedback'],
                'volume_air' => $volumeDisetujui,
                'lampiran' => $lampiranList,
            ]);

            if ($data['jenis_feedback'] === 'diterima' && ! empty($data['petugas_ids'])) {
                $this->syncTimPetugas(
                    $lockedLaporan,
                    $data['petugas_ids'],
                    $admin,
                    RiwayatPenugasan::SUMBER_FEEDBACK
                );
            }

            return [
                'feedback' => $feedback,
                'status_laporan' => $lockedLaporan->id_status_pengaduan,
            ];
        });

        $this->invalidateMapCache();

        return $result;
    }

    /**
     * Menugaskan tim petugas lapangan untuk distribusi droping air oleh admin (replace via sync).
     *
     * @param  array<int, string>  $petugasIds
     */
    public function tugaskanPetugas(LaporanDropingAir $laporan, array $petugasIds, User $admin): LaporanDropingAir
    {
        $assignedLaporan = DB::transaction(function () use ($laporan, $petugasIds, $admin) {
            $lockedLaporan = LaporanDropingAir::lockForUpdate()->findOrFail($laporan->id);

            if ($lockedLaporan->id_status_pengaduan === StatusPengaduan::DITOLAK) {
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
                aksi: 'tugaskan_petugas_droping_air',
                detail: "Menugaskan tim petugas ({$summaryPetugas}) ke permohonan droping air ID {$lockedLaporan->id}",
                targetIdUser: $uniqueIds[0] ?? null
            );

            return $lockedLaporan;
        });

        $this->invalidateMapCache();

        return $assignedLaporan;
    }

    /**
     * Petugas lapangan (atau Admin BPBD) menginput hasil survei pada permohonan droping air.
     */
    public function simpanSurvei(
        LaporanDropingAir $laporan,
        array $data,
        User $petugas,
        ?UploadedFile $dokumentasi = null
    ): SurveiDropingAir {
        $survei = DB::transaction(function () use ($laporan, $data, $petugas, $dokumentasi): SurveiDropingAir {
            $lockedLaporan = LaporanDropingAir::lockForUpdate()->findOrFail($laporan->id);

            if ($lockedLaporan->id_status_pengaduan !== StatusPengaduan::PROSES) {
                throw ValidationException::withMessages([
                    'id_laporan_droping' => 'Survei hanya dapat dilakukan pada permohonan droping air yang sudah disetujui awal (SP02).',
                ]);
            }

            if ($lockedLaporan->surveiLapangan()->exists()) {
                throw ValidationException::withMessages([
                    'id_laporan_droping' => 'Hasil survei untuk permohonan droping air ini sudah pernah dikirim.',
                ]);
            }

            $dokumentasiPath = $dokumentasi
                ? $this->storageService->storeDocument($dokumentasi, FileStorageService::DIR_SURVEI_DROPING_AIR)
                : null;

            $survei = SurveiDropingAir::create([
                'id_laporan_droping' => $lockedLaporan->id,
                'id_petugas' => $petugas->id,
                'tanggal_survei' => $data['tanggal_survei'] ?? now()->toDateString(),
                'kondisi_lapangan' => $data['kondisi_lapangan'],
                'hasil_survei' => $data['hasil_survei'],
                'rekomendasi_volume_air' => $data['rekomendasi_volume_air'] ?? null,
                'rekomendasi' => $data['rekomendasi'] ?? null,
                'dokumentasi' => $dokumentasiPath,
            ]);

            if (DB::getDriverName() === 'pgsql') {
                $lokasi = $data['lokasi'] ?? null;
                if (is_array($lokasi) && isset($lokasi['coordinates'][0], $lokasi['coordinates'][1])) {
                    DB::statement(
                        'UPDATE survei_droping_air SET lokasi = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?',
                        [(float) $lokasi['coordinates'][0], (float) $lokasi['coordinates'][1], $survei->id]
                    );
                } else {
                    DB::statement(
                        'UPDATE survei_droping_air SET lokasi = (SELECT lokasi FROM laporan_droping_air WHERE id = ?) WHERE id = ?',
                        [$lockedLaporan->id, $survei->id]
                    );
                }
            }

            return $survei;
        });

        $this->invalidateMapCache();

        return $survei;
    }

    /**
     * Rekap total volume air yang telah di-ACC Admin (status SP02 & SP03).
     * Mengambil volume_air dari feedback ACC terbaru dengan fallback ke volume pengajuan awal.
     *
     * @return array<string, mixed>
     */
    public function rekapVolumeAir(?int $tahun = null, ?string $idKecamatan = null, ?string $idTujuan = null): array
    {
        $version = (int) Cache::get(PetaSpasialController::CACHE_VERSION_KEY, 1);
        $cacheKey = sprintf(
            'droping_air:rekap_volume:v%d:%s:%s:%s',
            $version,
            $tahun !== null ? (string) $tahun : 'all',
            $idKecamatan ?: 'all',
            $idTujuan ?: 'all',
        );

        return Cache::remember($cacheKey, 300, function () use ($tahun, $idKecamatan, $idTujuan): array {
            $baseQuery = DB::table('laporan_droping_air as lda')
                ->leftJoin(
                    DB::raw("LATERAL (
                        SELECT fda.volume_air
                        FROM feedback_droping_air fda
                        WHERE fda.id_laporan_droping = lda.id
                          AND fda.deleted_at IS NULL
                          AND fda.jenis_feedback IN ('diterima', 'selesai')
                        ORDER BY fda.created_at DESC, fda.id DESC
                        LIMIT 1
                    ) as fb_acc"),
                    DB::raw('TRUE'),
                    '=',
                    DB::raw('TRUE')
                )
                ->leftJoin('desa as d', 'd.id', '=', 'lda.id_desa')
                ->leftJoin('tujuan_droping_air as tda', 'tda.id', '=', 'lda.id_tujuan_droping')
                ->whereNull('lda.deleted_at')
                ->whereIn('lda.id_status_pengaduan', [StatusPengaduan::PROSES, StatusPengaduan::SELESAI]);

            if ($tahun !== null) {
                CreatedAtYearFilter::apply($baseQuery, 'lda.created_at', $tahun);
            }

            if (! empty($idKecamatan)) {
                $baseQuery->where('d.id_kecamatan', $idKecamatan);
            }

            if (! empty($idTujuan)) {
                $baseQuery->where('lda.id_tujuan_droping', $idTujuan);
            }

            $statusRows = (clone $baseQuery)
                ->select([
                    'lda.id_status_pengaduan',
                    DB::raw('COUNT(*) as jumlah'),
                    DB::raw('COALESCE(SUM(lda.volume_air), 0) as volume_diajukan'),
                    DB::raw('COALESCE(SUM(COALESCE(fb_acc.volume_air, lda.volume_air)), 0) as volume_disetujui'),
                ])
                ->groupBy('lda.id_status_pengaduan')
                ->get()
                ->keyBy('id_status_pengaduan');

            $tujuanRows = (clone $baseQuery)
                ->select([
                    'lda.id_tujuan_droping',
                    DB::raw('COALESCE(tda.nama_tujuan, lda.id_tujuan_droping) as nama_tujuan'),
                    DB::raw('COUNT(*) as jumlah'),
                    DB::raw('COALESCE(SUM(lda.volume_air), 0) as volume_diajukan'),
                    DB::raw('COALESCE(SUM(COALESCE(fb_acc.volume_air, lda.volume_air)), 0) as volume_disetujui'),
                ])
                ->groupBy('lda.id_tujuan_droping', 'tda.nama_tujuan')
                ->orderBy('lda.id_tujuan_droping')
                ->get();

            $sp02 = $statusRows->get(StatusPengaduan::PROSES);
            $sp03 = $statusRows->get(StatusPengaduan::SELESAI);

            $totalPermohonan = (int) (($sp02->jumlah ?? 0) + ($sp03->jumlah ?? 0));
            $totalDiajukan = (float) (($sp02->volume_diajukan ?? 0) + ($sp03->volume_diajukan ?? 0));
            $totalDisetujui = (float) (($sp02->volume_disetujui ?? 0) + ($sp03->volume_disetujui ?? 0));

            return [
                'filter' => [
                    'tahun' => $tahun,
                    'id_kecamatan' => $idKecamatan,
                    'id_tujuan_droping' => $idTujuan,
                ],
                'total_permohonan' => $totalPermohonan,
                'total_volume_diajukan' => $totalDiajukan,
                'total_volume_disetujui' => $totalDisetujui,
                'rincian_status' => [
                    StatusPengaduan::PROSES => [
                        'jumlah' => (int) ($sp02->jumlah ?? 0),
                        'volume_diajukan' => (float) ($sp02->volume_diajukan ?? 0),
                        'volume_disetujui' => (float) ($sp02->volume_disetujui ?? 0),
                    ],
                    StatusPengaduan::SELESAI => [
                        'jumlah' => (int) ($sp03->jumlah ?? 0),
                        'volume_diajukan' => (float) ($sp03->volume_diajukan ?? 0),
                        'volume_disetujui' => (float) ($sp03->volume_disetujui ?? 0),
                    ],
                ],
                'rincian_tujuan' => $tujuanRows->map(fn ($row) => [
                    'id_tujuan_droping' => $row->id_tujuan_droping,
                    'nama_tujuan' => $row->nama_tujuan,
                    'jumlah' => (int) $row->jumlah,
                    'volume_diajukan' => (float) $row->volume_diajukan,
                    'volume_disetujui' => (float) $row->volume_disetujui,
                ])->values()->all(),
            ];
        });
    }
}
