<?php

namespace Modules\Laporan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Middleware\DecryptRouteParameters;
use App\Support\CreatedAtYearFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Auth\Models\LogAktivitasAdmin;
use Modules\Auth\Models\User;
use Modules\Laporan\Models\DropingAir\LaporanDropingAir;
use Modules\Laporan\Models\Geolistrik\LaporanGeolistrik;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use Modules\Laporan\Models\RiwayatPenugasan;
use OpenApi\Attributes as OA;

class RiwayatPenugasanController extends Controller
{
    /**
     * Pemetaan jenis laporan ke class model Eloquent terkait.
     *
     * @var array<string, class-string>
     */
    private const MODEL_MAP = [
        RiwayatPenugasan::JENIS_KEKERINGAN => LaporanKekeringan::class,
        RiwayatPenugasan::JENIS_DROPING_AIR => LaporanDropingAir::class,
        RiwayatPenugasan::JENIS_GEOLISTRIK => LaporanGeolistrik::class,
    ];

    /**
     * Daftar riwayat penugasan lintas jenis laporan dengan dukungan filter.
     */
    #[OA\Get(
        path: '/api/v1/riwayat-penugasan',
        summary: 'Daftar riwayat penugasan petugas (Admin & Petugas)',
        description: 'Admin dan Super Admin dapat memantau seluruh riwayat penugasan; Petugas Lapangan hanya melihat riwayat penugasan yang melibatkan dirinya; Warga mendapat 403.',
        tags: ['Riwayat Penugasan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'jenis_laporan', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['kekeringan', 'droping_air', 'geolistrik'])),
            new OA\Parameter(name: 'id_laporan', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'id_petugas', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'ditugaskan_oleh', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'sumber', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['feedback', 'tugaskan', 'backfill'])),
            new OA\Parameter(ref: '#/components/parameters/tahun_filter'),
            new OA\Parameter(name: 'tanggal_dari', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'tanggal_sampai', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(ref: '#/components/parameters/per_page'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Daftar riwayat penugasan terpaginasi',
                content: new OA\JsonContent(ref: '#/components/schemas/PaginatedRiwayatPenugasan'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
        ],
    )]
    public function daftarSemua(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->isWarga()) {
            return $this->forbiddenHistoryResponse();
        }

        $query = RiwayatPenugasan::query()->with(['penugas:id,nama_panjang']);

        if ($user->isPetugas()) {
            $query->forPetugas($user->id);
        }

        if ($request->filled('jenis_laporan')) {
            $query->where('jenis_laporan', $request->query('jenis_laporan'));
        }

        if ($request->filled('id_laporan')) {
            $idLaporan = (string) $request->query('id_laporan');
            if (DecryptRouteParameters::wasUnmasked($request, 'id_laporan')) {
                $query->where('id_laporan', $idLaporan);
            } else {
                $query->where('id_laporan', 'ILIKE', "%{$idLaporan}%");
            }
        }

        $this->applyCommonFilters($query, $request);

        $data = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 25), 100));

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Riwayat penugasan pada satu laporan kekeringan.
     */
    #[OA\Get(
        path: '/api/v1/laporan-kekeringan/{id}/riwayat-penugasan',
        summary: 'Riwayat penugasan laporan kekeringan',
        tags: ['Riwayat Penugasan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(ref: '#/components/parameters/per_page'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Riwayat penugasan laporan kekeringan', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedRiwayatPenugasan')),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function perLaporanKekeringan(Request $request, string $id): JsonResponse
    {
        return $this->paginateHistoryForLaporan($request, RiwayatPenugasan::JENIS_KEKERINGAN, $id);
    }

    /**
     * Riwayat penugasan pada satu permohonan droping air.
     */
    #[OA\Get(
        path: '/api/v1/laporan-droping-air/{id}/riwayat-penugasan',
        summary: 'Riwayat penugasan permohonan droping air',
        tags: ['Riwayat Penugasan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/droping_air_id'),
            new OA\Parameter(ref: '#/components/parameters/per_page'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Riwayat penugasan permohonan droping air', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedRiwayatPenugasan')),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function perLaporanDropingAir(Request $request, string $id): JsonResponse
    {
        return $this->paginateHistoryForLaporan($request, RiwayatPenugasan::JENIS_DROPING_AIR, $id);
    }

    /**
     * Riwayat penugasan pada satu permohonan geolistrik.
     */
    #[OA\Get(
        path: '/api/v1/laporan-geolistrik/{id}/riwayat-penugasan',
        summary: 'Riwayat penugasan permohonan geolistrik',
        tags: ['Riwayat Penugasan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/geolistrik_id'),
            new OA\Parameter(ref: '#/components/parameters/per_page'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Riwayat penugasan permohonan geolistrik', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedRiwayatPenugasan')),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function perLaporanGeolistrik(Request $request, string $id): JsonResponse
    {
        return $this->paginateHistoryForLaporan($request, RiwayatPenugasan::JENIS_GEOLISTRIK, $id);
    }

    /**
     * Memperbarui catatan pada satu entri riwayat penugasan (khusus Admin).
     */
    #[OA\Put(
        path: '/api/v1/riwayat-penugasan/{id}',
        summary: 'Perbarui catatan riwayat penugasan (Admin)',
        tags: ['Riwayat Penugasan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'RWP261200001')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'catatan', type: 'string', nullable: true, example: 'Pergantian petugas karena jadwal piket.'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Catatan riwayat penugasan berhasil diperbarui'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function perbaruiCatatan(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Admin yang dapat mengelola riwayat penugasan.',
            ], 403);
        }

        $validated = $request->validate([
            'catatan' => ['nullable', 'string', 'max:1000'],
        ]);

        $riwayat = RiwayatPenugasan::findOrFail($id);
        $riwayat->update([
            'catatan' => $validated['catatan'] ?? null,
        ]);
        $riwayat->load(['penugas:id,nama_panjang']);

        return response()->json([
            'success' => true,
            'message' => 'Catatan riwayat penugasan berhasil diperbarui.',
            'data' => $riwayat,
        ]);
    }

    /**
     * Menghapus (soft delete) satu entri riwayat penugasan tanpa mengubah tim aktif di pivot (Admin).
     */
    #[OA\Delete(
        path: '/api/v1/riwayat-penugasan/{id}',
        summary: 'Hapus entri riwayat penugasan (Admin)',
        tags: ['Riwayat Penugasan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'string', example: 'RWP261200001')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Entri riwayat penugasan berhasil dihapus'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function hapusRiwayat(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Admin yang dapat menghapus riwayat penugasan.',
            ], 403);
        }

        $riwayat = RiwayatPenugasan::findOrFail($id);
        $riwayat->delete();

        LogAktivitasAdmin::catat(
            idAdmin: $user->id,
            aksi: 'hapus_riwayat_penugasan',
            detail: "Menghapus entri riwayat penugasan {$riwayat->id} pada {$riwayat->jenis_laporan} ID {$riwayat->id_laporan}",
        );

        return response()->json([
            'success' => true,
            'message' => 'Riwayat penugasan berhasil dihapus.',
        ]);
    }

    private function paginateHistoryForLaporan(Request $request, string $jenis, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->isWarga()) {
            return $this->forbiddenHistoryResponse();
        }

        $modelClass = self::MODEL_MAP[$jenis];
        $laporan = $modelClass::findOrFail($id);

        if ($user->isPetugas() && ! $this->petugasCanAccessLaporanHistory($laporan, $jenis, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Data yang diminta tidak ditemukan.',
            ], 404);
        }

        $query = RiwayatPenugasan::query()
            ->with(['penugas:id,nama_panjang'])
            ->where('jenis_laporan', $jenis)
            ->where('id_laporan', $laporan->id);

        $this->applyCommonFilters($query, $request);

        $data = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 25), 100));

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    private function petugasCanAccessLaporanHistory(object $laporan, string $jenis, User $user): bool
    {
        if ($laporan->isAssignedToPetugas($user)) {
            return true;
        }

        return RiwayatPenugasan::query()
            ->where('jenis_laporan', $jenis)
            ->where('id_laporan', $laporan->id)
            ->forPetugas($user->id)
            ->exists();
    }

    private function applyCommonFilters(Builder $query, Request $request): void
    {
        if ($request->filled('id_petugas')) {
            $query->forPetugas((string) $request->query('id_petugas'));
        }

        if ($request->filled('ditugaskan_oleh')) {
            $query->where('ditugaskan_oleh', (string) $request->query('ditugaskan_oleh'));
        }

        if ($request->filled('sumber')) {
            $query->where('sumber', (string) $request->query('sumber'));
        }

        CreatedAtYearFilter::applyFromRequest($query, $request);

        if ($request->filled('tanggal_dari')) {
            $query->whereDate('created_at', '>=', (string) $request->query('tanggal_dari'));
        }

        if ($request->filled('tanggal_sampai')) {
            $query->whereDate('created_at', '<=', (string) $request->query('tanggal_sampai'));
        }
    }

    private function forbiddenHistoryResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Akses riwayat penugasan hanya tersedia untuk Admin dan Petugas Lapangan.',
        ], 403);
    }
}
