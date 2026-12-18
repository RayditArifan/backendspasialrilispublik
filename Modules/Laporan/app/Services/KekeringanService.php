<?php

namespace Modules\Laporan\Services;

use App\Services\FileStorageService;
use App\Services\WilayahResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Models\LogAktivitasAdmin;
use Modules\Auth\Models\User;
use Modules\Auth\Services\KeygenService;
use Modules\Laporan\Models\Kekeringan\FeedbackLaporan;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use Modules\Laporan\Models\Kekeringan\SurveiLapangan;
use Modules\Laporan\Models\RiwayatPenugasan;
use Modules\Laporan\Services\Concerns\InvalidatesMapCache;
use Modules\Laporan\Services\Concerns\SyncsTimPetugas;

class KekeringanService
{
    use InvalidatesMapCache, SyncsTimPetugas;

    public function __construct(
        protected FileStorageService $storageService,
        protected WilayahResolver $wilayahResolver,
    ) {}

    /**
     * Resolusi ID Desa dari koordinat atau fallback.
     */
    public function resolveDesaId(?string $idDesa, ?array $lokasi): ?string
    {
        if (! $idDesa && is_array($lokasi) && isset($lokasi['coordinates'][0], $lokasi['coordinates'][1])) {
            [$lng, $lat] = $lokasi['coordinates'];
            $wilayah = $this->wilayahResolver->resolve((float) $lat, (float) $lng);
            return $wilayah['id_desa'] ?? null;
        }

        return $idDesa;
    }

    /**
     * Buat laporan kekeringan baru (beserta foto fisik dan URL foto).
     */
    public function buatLaporan(array $data, ?User $user, array $uploadedFotos = []): LaporanKekeringan
    {
        $lokasi = $data['lokasi'] ?? null;
        $idDesa = $data['id_desa'];

        $allFotos = $this->storageService->combineUploadedAndUrls(
            $uploadedFotos,
            FileStorageService::DIR_LAPORAN_KEKERINGAN,
            $data['foto_url'] ?? []
        );

        if (empty($allFotos)) {
            throw ValidationException::withMessages([
                'foto' => 'Minimal 1 foto kondisi lapangan wajib dilampirkan.',
            ]);
        }

        try {
            $laporan = DB::transaction(function () use ($data, $user, $lokasi, $idDesa, $allFotos) {
                $hasCoords = is_array($lokasi) && isset($lokasi['coordinates'][0], $lokasi['coordinates'][1]);

                $laporan = new LaporanKekeringan;
                $laporan->id_user            = $user?->id;
                $laporan->id_desa            = $idDesa;
                $laporan->deskripsi          = $data['deskripsi'];
                $laporan->nama_pelapor       = $data['nama_pelapor'] ?? ($user?->nama_panjang);
                $laporan->kontak_pelapor     = $data['kontak_pelapor'] ?? ($user?->no_hp);
                $laporan->alamat_lokasi      = $data['alamat_lokasi'] ?? ($user?->alamat ?? 'Alamat tidak dispesifikasikan');
                $laporan->foto               = $allFotos;
                $laporan->tanggal_pelaporan  = now()->toDateString();
                $laporan->lokasi             = DB::raw('ST_SetSRID(ST_MakePoint(0, 0), 4326)');
                $laporan->save();

                if ($hasCoords) {
                    $lng = (float) $lokasi['coordinates'][0];
                    $lat = (float) $lokasi['coordinates'][1];
                    DB::statement(
                        'UPDATE laporan_kekeringan SET lokasi = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?',
                        [$lng, $lat, $laporan->id]
                    );
                } else {
                    DB::statement(
                        'UPDATE laporan_kekeringan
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

        
        Log::info('Laporan kekeringan baru', [
            'id_laporan' => $laporan->id,
            'id_desa'    => $laporan->id_desa,
            'id_user'    => $laporan->id_user,
        ]);

        return $laporan;
    }

    /**
     * Berikan feedback verifikasi (diterima/ditolak) dari admin pada laporan kekeringan.
     */
    public function berikanFeedback(
        LaporanKekeringan $laporan,
        array $data,
        User $admin,
        array $uploadedLampiran = []
    ): FeedbackLaporan {
        $tahapFeedback = $data['tahap_feedback'] ?? 'screening_awal';
        $laporan->loadMissing(['feedbacks:id,id_laporan,tahap_feedback,jenis_feedback', 'surveiLapangan:id,id_laporan']);
        $statusLaporan = $laporan->status_laporan;

        // Gate 1: Screening Awal hanya boleh dikirim ke laporan yang masih menunggu
        if ($tahapFeedback === 'screening_awal' && $statusLaporan !== 'menunggu') {
            throw ValidationException::withMessages([
                'tahap_feedback' => 'Screening awal hanya dapat dilakukan pada laporan yang masih menunggu.',
            ]);
        }

        // Gate 2: Keputusan akhir hanya boleh setelah ada survei yang terdaftar
        if ($tahapFeedback === 'keputusan_akhir') {
            $hasSurvei = $laporan->surveiLapangan()->exists();
            if (! $hasSurvei) {
                throw ValidationException::withMessages([
                    'tahap_feedback' => 'Keputusan akhir hanya dapat diberikan setelah hasil survei lapangan diinput oleh petugas.',
                ]);
            }
        }

        $feedback = DB::transaction(function () use ($data, $laporan, $admin, $uploadedLampiran, $tahapFeedback) {
            $lampiranList = ! empty($uploadedLampiran)
                ? $this->storageService->storeDocumentAttachments(
                    $uploadedLampiran,
                    FileStorageService::DIR_FEEDBACK_LAPORAN
                )
                : null;

            $feedback = FeedbackLaporan::create([
                'id_laporan'     => $laporan->id,
                'id_validator'   => $admin->id,
                'tahap_feedback' => $tahapFeedback,
                'jenis_feedback' => $data['jenis_feedback'],
                'pesan_feedback' => $data['pesan_feedback'],
                'lampiran'       => $lampiranList,
            ]);

            if ($data['jenis_feedback'] === 'diterima'
                && $tahapFeedback !== 'keputusan_akhir'
                && ! empty($data['petugas_ids'])) {
                $this->syncTimPetugas(
                    $laporan,
                    $data['petugas_ids'],
                    $admin,
                    RiwayatPenugasan::SUMBER_FEEDBACK
                );
            }

            if (! empty($data['status_berdasarkan_survei'])) {
                $laporan->update([
                    'status_berdasarkan_survei' => $data['status_berdasarkan_survei'],
                ]);
            }

            return $feedback;
        });

        $this->invalidateMapCache();

        return $feedback;
    }

    /**
     * Simpan hasil survei lapangan untuk laporan kekeringan yang diterima.
     */
    public function simpanSurvei(array $data, User $petugas, UploadedFile $dokumentasi): SurveiLapangan
    {
        $lokasi = $data['lokasi'] ?? null;
        unset($data['lokasi']);

        $survei = DB::transaction(function () use ($data, $petugas, $lokasi, $dokumentasi) {
            $lockedLaporan = LaporanKekeringan::lockForUpdate()->findOrFail($data['id_laporan']);

            if ($lockedLaporan->surveiLapangan()->exists()) {
                throw ValidationException::withMessages([
                    'id_laporan' => 'Hasil survei lapangan untuk laporan ini sudah pernah dikirim oleh petugas lain.',
                ]);
            }

            $pathDokumentasi = $this->storageService->storeFile(
                $dokumentasi,
                FileStorageService::DIR_SURVEI_LAPANGAN
            );

            try {
                $survei = new SurveiLapangan;
                $survei->id_laporan         = $lockedLaporan->id;
                $survei->id_petugas         = $petugas->id;
                $survei->tanggal_survei     = $data['tanggal_survei'];
                $survei->kondisi_kekeringan = $data['kondisi_kekeringan'];
                $survei->hasil_survei       = $data['hasil_survei'];
                $survei->rekomendasi        = $data['rekomendasi'] ?? null;
                $survei->dokumentasi        = $pathDokumentasi;
                $survei->lokasi             = DB::raw('ST_SetSRID(ST_MakePoint(0, 0), 4326)');
                $survei->save();

                if (is_array($lokasi) && ($lokasi['type'] ?? null) === 'Point' && isset($lokasi['coordinates'])) {
                    $geoJson = json_encode($lokasi, JSON_THROW_ON_ERROR);
                    DB::statement(
                        'UPDATE survei_lapangan SET lokasi = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) WHERE id = ?',
                        [$geoJson, $survei->id],
                    );
                } else {
                    DB::statement(
                        'UPDATE survei_lapangan
                         SET lokasi = COALESCE(
                             (SELECT lokasi FROM laporan_kekeringan WHERE id = ? LIMIT 1),
                             ST_SetSRID(ST_MakePoint(113.7000, -8.1700), 4326)
                         )
                         WHERE id = ?',
                        [$lockedLaporan->id, $survei->id]
                    );
                }

                return $survei;
            } catch (\Throwable $e) {
                $this->storageService->deleteFile($pathDokumentasi);
                throw $e;
            }
        });

        $this->invalidateMapCache();

        return $survei;
    }

    public function radiusPerkiraanMeter(): float
    {
        return $this->wilayahResolver->radiusPerkiraanMeter();
    }

    /**
     * Menugaskan tim petugas lapangan ke laporan kekeringan oleh admin (replace via sync).
     *
     * @param  array<int, string>  $petugasIds
     */
    public function tugaskanPetugas(LaporanKekeringan $laporan, array $petugasIds, User $admin): LaporanKekeringan
    {
        $assignedLaporan = DB::transaction(function () use ($laporan, $petugasIds, $admin) {
            // Pessimistic lock row untuk mencegah race condition penugasan ganda
            $lockedLaporan = LaporanKekeringan::lockForUpdate()->findOrFail($laporan->id);
            $lockedLaporan->loadMissing(['feedbacks:id,id_laporan,tahap_feedback,jenis_feedback', 'surveiLapangan:id,id_laporan']);

            // Gate: Hanya laporan yang telah lolos validasi awal (status diterima_awal atau dalam_survei) yang dapat ditugaskan
            if (! in_array($lockedLaporan->status_laporan, ['diterima_awal', 'dalam_survei'], true)) {
                throw ValidationException::withMessages([
                    'petugas_ids' => 'Penugasan petugas hanya dapat dilakukan pada laporan yang telah lolos validasi awal (status diterima_awal atau dalam_survei).',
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
                aksi: 'tugaskan_petugas',
                detail: "Menugaskan tim petugas ({$summaryPetugas}) ke laporan kekeringan ID {$lockedLaporan->id}",
                targetIdUser: $uniqueIds[0] ?? null
            );

            return $lockedLaporan;
        });

        $this->invalidateMapCache();

        return $assignedLaporan;
    }
}
