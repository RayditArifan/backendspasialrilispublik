<?php

namespace Modules\Laporan\Http\Controllers\Kekeringan;

use App\Http\Controllers\Controller;
use App\Support\CreatedAtYearFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Laporan\Http\Requests\Kekeringan\StoreSurveiLapanganRequest;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use Modules\Laporan\Models\Kekeringan\SurveiLapangan;
use Modules\Laporan\Services\KekeringanService;
use OpenApi\Attributes as OA;

class SurveiLapanganController extends Controller
{
    public function __construct(
        protected KekeringanService $kekeringanService,
    ) {}

    /**
     * Petugas Lapangan / Admin membuat catatan hasil survei lapangan.
     */
    #[OA\Post(
        path: '/api/v1/survei-lapangan',
        summary: 'Simpan hasil survei lapangan',
        description: 'Hanya `ptg` anggota tim (`tim_petugas`) atau Admin BPBD (`adm`); peran lain termasuk `sadm` dan `wrg` mendapat 403. Survei hanya boleh dibuat setelah laporan kekeringan lolos validasi awal (`diterima_awal`, contoh seeded: `KKR261000002`) dan maksimal 1 kali submit per laporan (submit ganda ditolak 422). `dokumentasi` WAJIB diunggah.',
        tags: ['Survei Lapangan'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['id_laporan', 'tanggal_survei', 'kondisi_kekeringan', 'hasil_survei', 'dokumentasi'],
                    properties: [
                        new OA\Property(property: 'id_laporan', type: 'string', example: 'KKR261000002', description: 'ID laporan kekeringan (format KKRYYMMXXXXX, 12 karakter) yang sudah diterima awal (seeded siap survei: `KKR261000002`).'),
                        new OA\Property(property: 'tanggal_survei', type: 'string', format: 'date', example: '2026-11-29'),
                        new OA\Property(property: 'kondisi_kekeringan', type: 'string', maxLength: 100, example: 'Kritis'),
                        new OA\Property(property: 'hasil_survei', type: 'string', example: 'Debit sumur 0,1 l/s; warga mengambil air dari sumber berjarak 2 km.'),
                        new OA\Property(property: 'rekomendasi', type: 'string', nullable: true, example: 'Droping air 5.000 liter per dua hari.'),
                        new OA\Property(property: 'dokumentasi', type: 'string', format: 'binary', description: 'PDF/JPEG/PNG/WebP maksimal 5 MB. WAJIB.'),
                        new OA\Property(property: 'lokasi', type: 'string', nullable: true, example: '{"type":"Point","coordinates":[113.7020,-8.1686]}', description: 'Opsional: GeoJSON Point dikirim sebagai string JSON pada multipart (jika kosong memakai titik laporan).'),
                    ],
                ),
            ),
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Hasil survei lapangan berhasil disimpan.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Hasil survei lapangan berhasil disimpan.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/SurveiLapangan'),
                    ],
                ),
            ),
            new OA\Response(
                response: 403,
                description: 'Hanya Petugas Lapangan atau Admin yang dapat membuat survei.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: false),
                        new OA\Property(property: 'message', type: 'string', example: 'Hanya Petugas Lapangan atau Admin yang dapat membuat survei.'),
                    ],
                ),
            ),
            new OA\Response(
                response: 422,
                description: 'Validasi gagal, atau laporan belum lolos validasi awal admin.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Survei lapangan hanya dapat dilakukan setelah laporan lolos validasi awal admin.'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        ],
    )]
    public function simpanSurvei(StoreSurveiLapanganRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $laporan = LaporanKekeringan::findOrFail($validated['id_laporan']);

        $screeningDiterima = $laporan->feedbacks()
            ->where('tahap_feedback', 'screening_awal')
            ->where('jenis_feedback', 'diterima')
            ->exists();

        $isDitolak = $laporan->feedbacks()
            ->where('jenis_feedback', 'ditolak')
            ->exists();

        if (! $screeningDiterima || $isDitolak) {
            return response()->json([
                'success' => false,
                'message' => 'Survei lapangan hanya dapat dilakukan setelah laporan lolos validasi awal admin.',
            ], 422);
        }

        // Gate Penugasan: Petugas hanya boleh mensurvei laporan yang ditugaskan kepadanya
        if ($user && $user->isPetugas() && ! $laporan->isAssignedToPetugas($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk mensurvei laporan ini karena tidak ditugaskan kepada Anda.',
            ], 403);
        }

        $survei = $this->kekeringanService->simpanSurvei($validated, $user, $request->file('dokumentasi'));
        $survei->load([
            'laporan:id,id_desa,deskripsi,tanggal_pelaporan',
            'petugas:id,nama_panjang,email',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Hasil survei lapangan berhasil disimpan.',
            'data'    => $survei,
        ], 201);
    }

    /**
     * List survei lapangan.
     */
    #[OA\Get(
        path: '/api/v1/survei-lapangan',
        summary: 'Daftar survei lapangan',
        description: 'Petugas hanya melihat survei miliknya; Admin dan Super Admin melihat semuanya. Urut `tanggal_survei` menurun.',
        tags: ['Survei Lapangan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/id_laporan_filter'),
            new OA\Parameter(ref: '#/components/parameters/tahun_filter'),
            new OA\Parameter(ref: '#/components/parameters/per_page'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Daftar survei terpaginasi',
                content: new OA\JsonContent(ref: '#/components/schemas/PaginatedSurveiLapangan'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        ],
    )]
    public function daftarSurvei(Request $request): JsonResponse
    {
        $user = $request->user();
        $isWarga = $user && $user->isWarga();
        $query = SurveiLapangan::query()
            ->with([
                'laporan' => $this->withLaporanStatus(['id', 'id_desa', 'deskripsi', 'tanggal_pelaporan']),
                'laporan.desa:id,nama_desa',
                $isWarga ? 'petugas:id,nama_panjang' : 'petugas:id,nama_panjang,email,no_hp',
            ])
            ->select([
                'id',
                'id_laporan',
                'id_petugas',
                'tanggal_survei',
                'kondisi_kekeringan',
                'hasil_survei',
                'rekomendasi',
                'dokumentasi',
                'created_at',
                'updated_at',
                DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'),
            ]);

        if ($user && $user->isPetugas()) {
            $query->where('id_petugas', $user->id);
        } elseif ($isWarga) {
            $query->whereHas('laporan', fn ($q) => $q->selesaiDiterima());
        }

        if ($request->filled('id_laporan')) {
            $request->validate(['id_laporan' => 'string|max:30']);
            $query->where('id_laporan', $request->id_laporan);
        }

        CreatedAtYearFilter::applyFromRequest($query, $request);

        $list = $query
            ->orderByDesc('tanggal_survei')
            ->orderByDesc('created_at')
            ->paginate(min($request->integer('per_page', 25), 100))
            ->through(function ($item) {
                $item->lokasi_parsed = $item->lokasi_geojson
                    ? json_decode($item->lokasi_geojson, true)
                    : null;
                unset($item->lokasi_geojson);

                return $item;
            });

        return response()->json([
            'success' => true,
            'data'    => $list,
        ]);
    }

    /**
     * Detail survei lapangan tertentu.
     */
    #[OA\Get(
        path: '/api/v1/survei-lapangan/{id}',
        summary: 'Detail survei lapangan',
        description: 'Menyertakan laporan kekeringan yang disurvei beserta fotonya.',
        tags: ['Survei Lapangan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/survei_lapangan_id'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detail survei lapangan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/SurveiLapangan'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function detailSurvei(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $isWarga = $user && $user->isWarga();

        $query = SurveiLapangan::query()
            ->with([
                'laporan' => $this->withLaporanStatus(['id', 'id_desa', 'deskripsi', 'tanggal_pelaporan', 'alamat_lokasi', 'foto']),
                'laporan.desa:id,nama_desa,id_kecamatan',
                'laporan.desa.kecamatan:id,nama_kecamatan',
                $isWarga ? 'petugas:id,nama_panjang' : 'petugas:id,nama_panjang,email,no_hp',
            ])
            ->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'))
            ->where('id', $id);

        if ($isWarga) {
            $query->whereHas('laporan', fn ($q) => $q->selesaiDiterima());
        }

        $survei = $query->firstOrFail();

        $survei->lokasi_parsed = $survei->lokasi_geojson
            ? json_decode($survei->lokasi_geojson, true)
            : null;
        unset($survei->lokasi_geojson);

        return response()->json([
            'success' => true,
            'data'    => $survei,
        ]);
    }

    /**
     * Eager-load relasi laporan dengan status_laporan terhitung di SQL
     * agar accessor model tidak memicu lazy-load N+1 dan Log::warning.
     *
     * @param  array<int, string>  $columns
     */
    private function withLaporanStatus(array $columns): \Closure
    {
        $statusSql = LaporanKekeringan::statusLaporanCaseSql('laporan_kekeringan');

        return static function ($query) use ($columns, $statusSql): void {
            $query->select(array_merge($columns, [
                DB::raw("({$statusSql}) as status_laporan"),
            ]));
        };
    }
}
