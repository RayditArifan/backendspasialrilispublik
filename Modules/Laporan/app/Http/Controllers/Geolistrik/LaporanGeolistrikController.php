<?php

namespace Modules\Laporan\Http\Controllers\Geolistrik;

use App\Http\Controllers\Controller;
use App\Support\CreatedAtYearFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Laporan\Http\Controllers\Concerns\FiltersLaporanById;
use Modules\Laporan\Http\Requests\Geolistrik\StoreFeedbackGeolistrikRequest;
use Modules\Laporan\Http\Requests\Geolistrik\StorePermohonanGeolistrikRequest;
use Modules\Laporan\Http\Requests\Geolistrik\StoreSurveiGeolistrikRequest;
use Modules\Laporan\Http\Requests\Geolistrik\TugaskanPetugasGeolistrikRequest;
use Modules\Laporan\Models\Geolistrik\LaporanGeolistrik;
use Modules\Laporan\Models\Geolistrik\TitikMataAir;
use Modules\Laporan\Services\GeolistrikService;
use OpenApi\Attributes as OA;

class LaporanGeolistrikController extends Controller
{
    use FiltersLaporanById;

    public function __construct(
        protected GeolistrikService $geolistrikService,
    ) {}

    /**
     * Warga membuat permohonan survei geolistrik / eksplorasi air tanah baru.
     */
    #[OA\Post(
        path: '/api/v1/laporan-geolistrik',
        summary: 'Ajukan permohonan survei geolistrik',
        description: 'Wajib login (semua peran). ID tiket permohonan berformat GEOYYMMXXXXX (12 karakter) dibuat otomatis saat pengajuan. Minimal 1 file `foto` atau 1 `foto_url` WAJIB disertakan.',
        tags: ['Geolistrik'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Kirim `multipart/form-data` bila mengunggah file `foto`, atau `application/json` (dengan `foto_url`).',
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        required: ['deskripsi', 'foto'],
                        properties: [
                            new OA\Property(property: 'deskripsi', type: 'string', example: 'Permohonan survei geolistrik untuk rencana sumur bor pesantren, 300 santri kekurangan air.'),
                            new OA\Property(property: 'id_desa', type: 'string', nullable: true, description: 'Kode PUM desa/kelurahan (kdepum). Kosongkan agar terdeteksi otomatis dari koordinat atau desa akun; contoh untuk (-8.1724, 113.7001): `35.09.19.1006`.'),
                            new OA\Property(property: 'latitude', type: 'number', format: 'float', nullable: true, example: -8.1724),
                            new OA\Property(property: 'longitude', type: 'number', format: 'float', nullable: true, example: 113.7001),
                            new OA\Property(property: 'alamat_lokasi', type: 'string', nullable: true, example: 'Jl. Kalimantan No. 12, Sumbersari'),
                            new OA\Property(
                                property: 'foto',
                                type: 'array',
                                description: 'Wajib minimal 1 file foto (JPG, PNG, WebP maks 100 KB per file; maks 5 file) jika tidak mengirim `foto_url`.',
                                items: new OA\Items(type: 'string', format: 'binary')
                            ),
                        ],
                    ),
                ),
                new OA\JsonContent(
                    required: ['deskripsi', 'foto_url'],
                    properties: [
                        new OA\Property(property: 'deskripsi', type: 'string', example: 'Permohonan survei geolistrik untuk rencana sumur bor pesantren, 300 santri kekurangan air.'),
                        new OA\Property(property: 'id_desa', type: 'string', nullable: true, example: null, description: 'Kode PUM desa/kelurahan (kdepum). Opsional (`null` = deteksi otomatis dari koordinat/akun).'),
                        new OA\Property(property: 'lokasi', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
                        new OA\Property(property: 'alamat_lokasi', type: 'string', nullable: true, example: 'Jl. Kalimantan No. 12, Sumbersari'),
                        new OA\Property(property: 'foto_url', type: 'array', minItems: 1, maxItems: 5, description: 'Wajib minimal 1 URL foto eksternal (maksimal 5 URL, panjang maksimal 100 karakter per URL) jika tidak mengunggah file `foto`.', items: new OA\Items(type: 'string', format: 'uri', maxLength: 100), example: ['https://example.com/lokasi-geolistrik.webp']),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Permohonan survei geolistrik berhasil diajukan dan menunggu telaah teknis BPBD.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Permohonan survei geolistrik berhasil diajukan dan menunggu telaah teknis BPBD.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/LaporanGeolistrik'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function buatPermohonan(StorePermohonanGeolistrikRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $idDesa = $this->geolistrikService->resolveDesaId(
            $validated['id_desa'] ?? null,
            $validated['lokasi'] ?? null,
            $user->id_desa ?? null
        );

        if (empty($idDesa)) {
            return response()->json([
                'success' => false,
                'message' => 'Desa tidak ditemukan. Pastikan koordinat berada di Kabupaten Jember atau sertakan id_desa.',
            ], 422);
        }

        $validated['id_desa'] = $idDesa;
        $rawFotos = $request->hasFile('foto') ? $request->file('foto') : [];
        $uploadedFotos = is_array($rawFotos) ? $rawFotos : [$rawFotos];

        $laporan = $this->geolistrikService->buatPermohonan($validated, $user, $uploadedFotos);

        // Reload dengan ST_AsGeoJSON agar lokasi_parsed tersedia konsisten dengan endpoint detail
        $laporan = LaporanGeolistrik::query()
            ->with([
                'pelapor:id,nama_panjang,email,no_hp',
                'desa:id,id_kecamatan,nama_desa',
                'desa.kecamatan:id,nama_kecamatan',
            ])
            ->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'))
            ->findOrFail($laporan->id);

        $laporan->lokasi_parsed = $laporan->lokasi_geojson
            ? json_decode($laporan->lokasi_geojson, true)
            : null;
        unset($laporan->lokasi_geojson);

        return response()->json([
            'success' => true,
            'message' => 'Permohonan survei geolistrik berhasil diajukan dan menunggu telaah teknis BPBD.',
            'data'    => $laporan,
        ], 201);
    }

    /**
     * Menampilkan daftar permohonan survei geolistrik.
     */
    #[OA\Get(
        path: '/api/v1/laporan-geolistrik',
        summary: 'Daftar permohonan geolistrik',
        description: 'Admin dan Super Admin melihat semua permohonan; Petugas hanya melihat permohonan yang ditugaskan kepadanya; Warga hanya melihat miliknya sendiri. Setiap baris menyertakan `latest_feedback` dan `latest_survei`.',
        tags: ['Geolistrik'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/nomor_referensi_filter'),
            new OA\Parameter(ref: '#/components/parameters/id_desa_filter'),
            new OA\Parameter(ref: '#/components/parameters/id_kecamatan_filter'),
            new OA\Parameter(ref: '#/components/parameters/lat_optional'),
            new OA\Parameter(ref: '#/components/parameters/lng_optional'),
            new OA\Parameter(ref: '#/components/parameters/radius_km_filter'),
            new OA\Parameter(ref: '#/components/parameters/tahun_filter'),
            new OA\Parameter(ref: '#/components/parameters/per_page_20'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Daftar permohonan terpaginasi',
                content: new OA\JsonContent(ref: '#/components/schemas/PaginatedLaporanGeolistrik'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        ],
    )]
    public function daftarPermohonan(Request $request): JsonResponse
    {
        $user = $request->user();
        $isWarga = $user && $user->isWarga();

        $query = LaporanGeolistrik::query()
            ->with([
                'pelapor:id,nama_panjang,email,no_hp',
                $isWarga ? 'timPetugas:id,nama_panjang' : 'timPetugas:id,nama_panjang,email,no_hp',
                'desa:id,id_kecamatan,nama_desa',
                'desa.kecamatan:id,nama_kecamatan',
                'latestFeedback',
                'latestFeedback.admin:id,nama_panjang',
                'latestSurvei',
                'latestSurvei.petugas:id,nama_panjang',
            ])
            ->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'));

        if ($user && $user->isWarga()) {
            $query->where('id_user', $user->id);
        } elseif ($user && $user->isPetugas()) {
            $query->assignedToPetugas($user->id);
        }

        if ($request->filled('id_desa')) {
            $query->where('id_desa', $request->query('id_desa'));
        }

        if ($request->filled('id_kecamatan')) {
            $query->where('id_desa', 'like', $request->query('id_kecamatan').'.%');
        }

        $lat = $request->query('latitude') ?? $request->query('lat');
        $lng = $request->query('longitude') ?? $request->query('lng');
        if ($lat !== null && $lng !== null && is_numeric($lat) && is_numeric($lng)) {
            $radiusKm = (float) $request->query('radius_km', 10);
            $radiusMeter = max(100.0, $radiusKm * 1000);
            $query->whereRaw(
                'ST_DWithin(lokasi::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                [(float) $lng, (float) $lat, $radiusMeter]
            );
        }

        $this->applyTicketIdFilter($query, $request);
        CreatedAtYearFilter::applyFromRequest($query, $request);

        $list = $query
            ->orderByDesc('tanggal_pelaporan')
            ->orderByDesc('created_at')
            ->paginate(min($request->integer('per_page', 20), 100))
            ->through(function ($lap) {
                $lap->lokasi_parsed = $lap->lokasi_geojson
                    ? json_decode($lap->lokasi_geojson, true)
                    : null;
                unset($lap->lokasi_geojson);

                return $lap;
            });

        return response()->json([
            'success' => true,
            'data'    => $list,
        ]);
    }

    /**
     * Menampilkan detail satu permohonan geolistrik.
     */
    #[OA\Get(
        path: '/api/v1/laporan-geolistrik/{id}',
        summary: 'Detail permohonan geolistrik',
        description: 'Menyertakan seluruh feedback dan hasil survei beserta titik mata air temuan. Warga hanya dapat membuka permohonan miliknya (404 bila bukan miliknya).',
        tags: ['Geolistrik'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/geolistrik_id'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detail permohonan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/LaporanGeolistrik'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function detailPermohonan(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $isWarga = $user && $user->isWarga();

        $query = LaporanGeolistrik::query()
            ->with([
                'pelapor:id,nama_panjang,email,no_hp',
                $isWarga ? 'timPetugas:id,nama_panjang' : 'timPetugas:id,nama_panjang,email,no_hp',
                'desa:id,id_kecamatan,nama_desa',
                'desa.kecamatan:id,nama_kecamatan',
                'feedbacks.admin:id,nama_panjang',
                'surveis.petugas:id,nama_panjang',
                'surveis.titikMataAir' => function ($q) {
                    $q->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'));
                },
            ])
            ->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'));

        if ($user && $user->isWarga()) {
            $query->where('id_user', $user->id);
        } elseif ($user && $user->isPetugas()) {
            $query->assignedToPetugas($user->id);
        }

        $query->where('id', $id);

        $laporan = $query->firstOrFail();

        $laporan->lokasi_parsed = $laporan->lokasi_geojson
            ? json_decode($laporan->lokasi_geojson, true)
            : null;
        unset($laporan->lokasi_geojson);

        if ($laporan->surveis) {
            foreach ($laporan->surveis as $survei) {
                if ($survei->titikMataAir) {
                    foreach ($survei->titikMataAir as $titik) {
                        $titik->lokasi_parsed = $titik->lokasi_geojson
                            ? json_decode($titik->lokasi_geojson, true)
                            : null;
                        unset($titik->lokasi_geojson);
                    }
                }
            }
        }

        return response()->json([
            'success' => true,
            'data'    => $laporan,
        ]);
    }

    /**
     * Admin BPBD memberikan telaah/feedback pada permohonan geolistrik.
     */
    #[OA\Post(
        path: '/api/v1/laporan-geolistrik/{id}/feedback',
        summary: 'Telaah permohonan geolistrik (Admin)',
        description: 'Hanya Admin/Super Admin (`adm`/`sadm`). Gunakan `revisi` bila permohonan perlu dilengkapi pemohon sebelum disurvei.',
        tags: ['Geolistrik'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/geolistrik_id'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Kirim `multipart/form-data` bila menyertakan `lampiran` (maks 3 file, PDF/JPG/PNG/WebP maks 5 MB), atau `application/json`.',
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        required: ['jenis_feedback', 'pesan_feedback'],
                        properties: [
                            new OA\Property(property: 'jenis_feedback', type: 'string', enum: ['diterima', 'ditolak', 'revisi'], example: 'diterima'),
                            new OA\Property(property: 'pesan_feedback', type: 'string', example: 'Permohonan disetujui, tim geolistrik dijadwalkan minggu depan.'),
                            new OA\Property(property: 'petugas_ids', type: 'array', minItems: 2, nullable: true, example: ['PTG2611000001', 'PTG2611000002'], description: 'Opsional; bila dikirim saat diterima, wajib minimal 2 ID petugas lapangan (ptg).', items: new OA\Items(type: 'string', example: 'PTG2611000001')),
                            new OA\Property(property: 'lampiran', type: 'array', maxItems: 3, nullable: true, description: 'PDF/JPEG/PNG/WebP maksimal 5 MB.', items: new OA\Items(type: 'string', format: 'binary')),
                        ],
                    ),
                ),
                new OA\JsonContent(
                    required: ['jenis_feedback', 'pesan_feedback'],
                    properties: [
                        new OA\Property(property: 'jenis_feedback', type: 'string', enum: ['diterima', 'ditolak', 'revisi'], example: 'diterima'),
                        new OA\Property(property: 'pesan_feedback', type: 'string', example: 'Permohonan disetujui, tim geolistrik dijadwalkan minggu depan.'),
                        new OA\Property(property: 'petugas_ids', type: 'array', minItems: 2, nullable: true, example: ['PTG2611000001', 'PTG2611000002'], description: 'Opsional; bila dikirim saat diterima, wajib minimal 2 ID petugas lapangan (ptg).', items: new OA\Items(type: 'string', example: 'PTG2611000001')),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: "Verifikasi geolistrik dengan status '<jenis_feedback>' berhasil disimpan.",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: "Verifikasi geolistrik dengan status 'diterima' berhasil disimpan."),
                        new OA\Property(property: 'data', ref: '#/components/schemas/FeedbackGeolistrik'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function berikanFeedback(StoreFeedbackGeolistrikRequest $request, string $id): JsonResponse
    {
        $admin = $request->user();
        $laporan = LaporanGeolistrik::findOrFail($id);

        $uploadedLampiran = $request->hasFile('lampiran') ? $request->file('lampiran') : [];
        $feedback = $this->geolistrikService->berikanFeedback($laporan, $request->validated(), $admin, $uploadedLampiran);
        $feedback->load(['admin:id,nama_panjang']);

        return response()->json([
            'success' => true,
            'message' => "Verifikasi geolistrik dengan status '{$feedback->jenis_feedback}' berhasil disimpan.",
            'data'    => $feedback,
        ], 201);
    }

    /**
     * Admin menugaskan tim petugas lapangan untuk melakukan survei geolistrik.
     */
    #[OA\Post(
        path: '/api/v1/laporan-geolistrik/{id}/tugaskan',
        summary: 'Tugaskan tim petugas lapangan ke permohonan geolistrik (Admin)',
        description: 'Hanya peran `adm` atau `sadm` yang berhak menugaskan petugas. Mengganti (replace/sync) seluruh anggota tim pada permohonan dengan minimal 2 petugas ber-role `ptg`. Aksi ini dicatat ke log audit admin.',
        tags: ['Geolistrik'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/geolistrik_id'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['petugas_ids'],
                properties: [
                    new OA\Property(
                        property: 'petugas_ids',
                        type: 'array',
                        minItems: 2,
                        example: ['PTG2611000001', 'PTG2611000002'],
                        items: new OA\Items(type: 'string', example: 'PTG2611000001'),
                        description: 'Daftar ID user petugas yang ditugaskan (minimal 2 petugas ber-role ptg). Menggantikan tim sebelumnya.',
                    ),
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Tim petugas lapangan berhasil ditugaskan ke permohonan geolistrik.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Tim petugas (Budi Santoso, Agus Pratama) berhasil ditugaskan ke permohonan geolistrik ini.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/LaporanGeolistrik'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function tugaskanPetugas(TugaskanPetugasGeolistrikRequest $request, string $id): JsonResponse
    {
        $admin = $request->user();
        $laporan = LaporanGeolistrik::findOrFail($id);
        $petugasIds = $request->validated('petugas_ids');

        $laporan = $this->geolistrikService->tugaskanPetugas($laporan, $petugasIds, $admin);
        $laporan->load([
            'pelapor:id,nama_panjang,email,no_hp',
            'timPetugas:id,nama_panjang,email,no_hp',
            'desa:id,id_kecamatan,nama_desa',
            'desa.kecamatan:id,nama_kecamatan',
        ]);
        $petugasNames = $laporan->timPetugas->pluck('nama_panjang')->implode(', ');

        return response()->json([
            'success' => true,
            'message' => "Tim petugas ({$petugasNames}) berhasil ditugaskan ke permohonan geolistrik ini.",
            'data'    => $laporan,
        ]);
    }

    /**
     * Petugas Lapangan menginput hasil survei pengukuran geolistrik & temuan titik mata air.
     */
    #[OA\Post(
        path: '/api/v1/laporan-geolistrik/{id}/survei',
        summary: 'Simpan hasil survei geolistrik (Petugas)',
        description: 'Hanya Petugas Lapangan anggota tim (`tim_petugas`) atau Admin BPBD (`adm`); peran lain termasuk `sadm` dan `wrg` mendapat 403. Maksimal 1 hasil survei per permohonan (submit ganda ditolak 422). Jika `tanggal_survei` kosong, otomatis diisi tanggal hari ini.',
        tags: ['Geolistrik'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID tiket permohonan geolistrik yang sudah disetujui dan belum memiliki survei (contoh seeded siap survei: `GEO261000011`).',
                schema: new OA\Schema(type: 'string', example: 'GEO261000011'),
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Kirim `multipart/form-data` bila mengunggah file `dokumentasi` (kirim `titik_mata_air` sebagai string JSON), atau `application/json`.',
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        required: ['catatan_hasil'],
                        properties: [
                            new OA\Property(property: 'tanggal_survei', type: 'string', format: 'date', example: '2026-11-29', nullable: true),
                            new OA\Property(property: 'catatan_hasil', type: 'string', example: 'Akuifer terdeteksi pada kedalaman 60 meter dengan debit potensial 2 l/s.'),
                            new OA\Property(property: 'dokumentasi', type: 'string', format: 'binary', nullable: true, description: 'PDF/JPEG/PNG/WebP maksimal 5 MB.'),
                            new OA\Property(
                                property: 'titik_mata_air',
                                type: 'string',
                                nullable: true,
                                description: 'Opsional pada multipart: array JSON berisi object `{coordinates:[lng,lat], keterangan}`.',
                                example: '[{"coordinates":[113.7020,-8.1686],"keterangan":"Potensi akuifer air tanah"}]'
                            ),
                        ],
                    ),
                ),
                new OA\JsonContent(
                    required: ['catatan_hasil'],
                    properties: [
                        new OA\Property(property: 'tanggal_survei', type: 'string', format: 'date', example: '2026-11-29', nullable: true),
                        new OA\Property(property: 'catatan_hasil', type: 'string', example: 'Akuifer terdeteksi pada kedalaman 60 meter dengan debit potensial 2 l/s.'),
                        new OA\Property(
                            property: 'titik_mata_air',
                            type: 'array',
                            nullable: true,
                            description: 'Titik temuan mata air / rekomendasi sumur bor.',
                            items: new OA\Items(
                                type: 'object',
                                properties: [
                                    new OA\Property(property: 'coordinates', type: 'array', description: '[longitude, latitude]', items: new OA\Items(type: 'number'), example: [113.7020, -8.1686]),
                                    new OA\Property(property: 'keterangan', type: 'string', nullable: true, example: 'Potensi akuifer air tanah'),
                                    new OA\Property(property: 'foto_scan', type: 'string', nullable: true, description: 'Path hasil unggahan (maks 100 karakter); bila kosong memakai dokumentasi survei.', example: 'mata-air/MataAir-2026-11-a8f9c2d1b4.webp'),
                                ],
                            ),
                        ),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Hasil survei geolistrik dan identifikasi titik mata air berhasil disimpan.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Hasil survei geolistrik dan identifikasi titik mata air berhasil disimpan.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/SurveiGeolistrik'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function simpanSurvei(StoreSurveiGeolistrikRequest $request, string $id): JsonResponse
    {
        $petugas = $request->user();
        $laporan = LaporanGeolistrik::findOrFail($id);

        // Gate Penugasan: Petugas hanya boleh mensurvei permohonan yang ditugaskan kepadanya
        if ($petugas && $petugas->isPetugas() && ! $laporan->isAssignedToPetugas($petugas)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk mensurvei permohonan geolistrik ini karena tidak ditugaskan kepada Anda.',
            ], 403);
        }

        $dokumentasi = $request->hasFile('dokumentasi') ? $request->file('dokumentasi') : null;
        $survei = $this->geolistrikService->simpanSurvei($laporan, $request->validated(), $petugas, $dokumentasi);

        $survei->load([
            'petugas:id,nama_panjang',
            'titikMataAir' => function ($q) {
                $q->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'));
            },
        ]);

        if ($survei->titikMataAir) {
            foreach ($survei->titikMataAir as $titik) {
                $titik->lokasi_parsed = $titik->lokasi_geojson
                    ? json_decode($titik->lokasi_geojson, true)
                    : null;
                unset($titik->lokasi_geojson);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Hasil survei geolistrik dan identifikasi titik mata air berhasil disimpan.',
            'data'    => $survei,
        ], 201);
    }

    /**
     * Menampilkan katalog publik seluruh sebaran titik mata air / potensi sumur bor hasil geolistrik.
     */
    #[OA\Get(
        path: '/api/v1/titik-mata-air',
        summary: 'Katalog publik titik mata air',
        description: 'Sebaran seluruh titik mata air / sumur bor hasil geolistrik beserta laporan dan petugasnya. Bawaan 50 baris per halaman, maksimal 200.',
        tags: ['Geolistrik'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/tahun_filter'),
            new OA\Parameter(ref: '#/components/parameters/per_page_50'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Katalog titik mata air terpaginasi',
                content: new OA\JsonContent(ref: '#/components/schemas/PaginatedTitikMataAir'),
            ),
        ],
    )]
    public function katalogTitikMataAir(Request $request): JsonResponse
    {
        $query = TitikMataAir::query()
            ->with([
                'surveiGeolistrik:id,id_laporan_geolistrik,id_petugas,tanggal_survei,catatan_hasil',
                'surveiGeolistrik.petugas:id,nama_panjang',
                'surveiGeolistrik.laporan:id,id_desa,alamat_lokasi',
                'surveiGeolistrik.laporan.desa:id,id_kecamatan,nama_desa',
                'surveiGeolistrik.laporan.desa.kecamatan:id,nama_kecamatan',
            ])
            ->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'));

        CreatedAtYearFilter::applyFromRequest($query, $request);

        $titikList = $query
            ->orderByDesc('created_at')
            ->paginate(min($request->integer('per_page', 50), 200))
            ->through(function ($item) {
                $item->lokasi_parsed = $item->lokasi_geojson
                    ? json_decode($item->lokasi_geojson, true)
                    : null;
                unset($item->lokasi_geojson);

                return $item;
            });

        return response()->json([
            'success' => true,
            'data'    => $titikList,
        ]);
    }
}
