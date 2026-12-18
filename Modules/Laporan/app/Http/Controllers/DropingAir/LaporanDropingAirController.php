<?php

namespace Modules\Laporan\Http\Controllers\DropingAir;

use App\Http\Controllers\Controller;
use App\Support\CreatedAtYearFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Laporan\Http\Controllers\Concerns\FiltersLaporanById;
use Modules\Laporan\Http\Requests\DropingAir\StoreFeedbackDropingAirRequest;
use Modules\Laporan\Http\Requests\DropingAir\StorePermohonanDropingAirRequest;
use Modules\Laporan\Http\Requests\DropingAir\StoreSurveiDropingAirRequest;
use Modules\Laporan\Http\Requests\DropingAir\TugaskanPetugasDropingAirRequest;
use Modules\Laporan\Models\DropingAir\LaporanDropingAir;
use Modules\Laporan\Models\DropingAir\StatusPengaduan;
use Modules\Laporan\Models\DropingAir\TujuanDropingAir;
use Modules\Laporan\Services\DropingAirService;
use OpenApi\Attributes as OA;

class LaporanDropingAirController extends Controller
{
    use FiltersLaporanById;

    public function __construct(
        protected DropingAirService $dropingAirService,
    ) {}

    /**
     * Warga membuat pengajuan permohonan droping air bersih.
     */
    #[OA\Post(
        path: '/api/v1/laporan-droping-air',
        summary: 'Ajukan permohonan droping air',
        description: 'Wajib login (semua peran). Daftar `id_tujuan_droping` diambil dari GET /api/v1/tujuan-droping-air (TDA01, TDA02, TDA03, TDA04) dan `id_status_pengaduan` diisi otomatis (SP01). Bila `id_desa` kosong, desa di-resolve dari koordinat. Minimal 1 file `foto` atau 1 `foto_url` WAJIB disertakan.',
        tags: ['Droping Air'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Kirim `multipart/form-data` bila mengunggah file `foto`, atau `application/json` (dengan `foto_url`).',
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        required: ['id_tujuan_droping', 'volume_air', 'deskripsi', 'foto'],
                        properties: [
                            new OA\Property(property: 'id_tujuan_droping', type: 'string', enum: ['TDA01', 'TDA02', 'TDA03', 'TDA04'], example: 'TDA01'),
                            new OA\Property(property: 'volume_air', type: 'number', format: 'float', minimum: 1, description: 'Satuan liter; minimal 1.', example: 5000),
                            new OA\Property(property: 'deskripsi', type: 'string', example: 'Air bersih untuk 15 KK di RT 03, sumur dan sungai kering.'),
                            new OA\Property(property: 'id_desa', type: 'string', nullable: true, description: 'Kode PUM desa/kelurahan (kdepum). Kosongkan agar terdeteksi otomatis dari koordinat atau desa akun; contoh untuk (-8.1724, 113.7001): `35.09.19.1006`.'),
                            new OA\Property(property: 'latitude', type: 'number', format: 'float', nullable: true, example: -8.1724),
                            new OA\Property(property: 'longitude', type: 'number', format: 'float', nullable: true, example: 113.7001),
                            new OA\Property(property: 'alamat_lokasi', type: 'string', nullable: true, example: 'Dusun Krajan RT 03'),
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
                    required: ['id_tujuan_droping', 'volume_air', 'deskripsi', 'foto_url'],
                    properties: [
                        new OA\Property(property: 'id_tujuan_droping', type: 'string', enum: ['TDA01', 'TDA02', 'TDA03', 'TDA04'], example: 'TDA01'),
                        new OA\Property(property: 'volume_air', type: 'number', format: 'float', minimum: 1, description: 'Satuan liter; minimal 1.', example: 5000),
                        new OA\Property(property: 'deskripsi', type: 'string', example: 'Air bersih untuk 15 KK di RT 03, sumur dan sungai kering.'),
                        new OA\Property(property: 'id_desa', type: 'string', nullable: true, example: null, description: 'Kode PUM desa/kelurahan (kdepum). Opsional (`null` = deteksi otomatis dari koordinat/akun).'),
                        new OA\Property(property: 'lokasi', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
                        new OA\Property(property: 'alamat_lokasi', type: 'string', nullable: true, example: 'Dusun Krajan RT 03'),
                        new OA\Property(property: 'foto_url', type: 'array', minItems: 1, maxItems: 5, description: 'Wajib minimal 1 URL foto eksternal (maksimal 5 URL, panjang maksimal 100 karakter per URL) jika tidak mengunggah file `foto`.', items: new OA\Items(type: 'string', format: 'uri', maxLength: 100), example: ['https://example.com/bukti-droping.webp']),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Permohonan bantuan droping air berhasil diajukan dan sedang menunggu verifikasi BPBD.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Permohonan bantuan droping air berhasil diajukan dan sedang menunggu verifikasi BPBD.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/LaporanDropingAir'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function buatPermohonan(StorePermohonanDropingAirRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $idDesa = $this->dropingAirService->resolveDesaId(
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

        $laporan = $this->dropingAirService->buatPermohonan($validated, $user, $uploadedFotos);

        // Reload dengan ST_AsGeoJSON agar lokasi_parsed tersedia konsisten dengan endpoint detail
        $laporan = LaporanDropingAir::query()
            ->with([
                'pelapor:id,nama_panjang,email,no_hp',
                'desa:id,id_kecamatan,nama_desa',
                'desa.kecamatan:id,nama_kecamatan',
                'statusPengaduan:id,status_pengaduan',
                'tujuanDroping:id,nama_tujuan',
            ])
            ->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'))
            ->findOrFail($laporan->id);

        $laporan->lokasi_parsed = $laporan->lokasi_geojson
            ? json_decode($laporan->lokasi_geojson, true)
            : null;
        unset($laporan->lokasi_geojson);

        if ($laporan->relationLoaded('surveiLapangan')) {
            $laporan->surveiLapangan->each(static function ($survei): void {
                $survei->lokasi_parsed = $survei->lokasi_geojson
                    ? json_decode($survei->lokasi_geojson, true)
                    : null;
                unset($survei->lokasi_geojson);
            });
        }

        return response()->json([
            'success' => true,
            'message' => 'Permohonan bantuan droping air berhasil diajukan dan sedang menunggu verifikasi BPBD.',
            'data' => $laporan,
        ], 201);
    }

    /**
     * Menampilkan daftar permohonan droping air.
     */
    #[OA\Get(
        path: '/api/v1/laporan-droping-air',
        summary: 'Daftar permohonan droping air',
        description: 'Admin dan Super Admin melihat semua permohonan; Petugas hanya melihat yang ditugaskan kepadanya; Warga hanya melihat miliknya sendiri. Urut `tanggal_pelaporan` menurun.',
        tags: ['Droping Air'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/nomor_referensi_filter'),
            new OA\Parameter(ref: '#/components/parameters/status_filter'),
            new OA\Parameter(ref: '#/components/parameters/tujuan_filter'),
            new OA\Parameter(ref: '#/components/parameters/id_desa_filter'),
            new OA\Parameter(ref: '#/components/parameters/id_kecamatan_filter'),
            new OA\Parameter(ref: '#/components/parameters/lat_optional'),
            new OA\Parameter(ref: '#/components/parameters/lng_optional'),
            new OA\Parameter(ref: '#/components/parameters/radius_km_filter'),
            new OA\Parameter(ref: '#/components/parameters/tahun_filter'),
            new OA\Parameter(ref: '#/components/parameters/per_page'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Daftar permohonan terpaginasi',
                content: new OA\JsonContent(ref: '#/components/schemas/PaginatedLaporanDropingAir'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        ],
    )]
    public function daftarPermohonan(Request $request): JsonResponse
    {
        $user = $request->user();
        $isWarga = $user && $user->isWarga();

        $query = LaporanDropingAir::query()
            ->with([
                'pelapor:id,nama_panjang,email,no_hp',
                $isWarga ? 'timPetugas:id,nama_panjang' : 'timPetugas:id,nama_panjang,email,no_hp',
                'desa:id,id_kecamatan,nama_desa',
                'desa.kecamatan:id,nama_kecamatan',
                'statusPengaduan:id,status_pengaduan',
                'tujuanDroping:id,nama_tujuan',
                'latestFeedback' => function ($q) use ($isWarga): void {
                    if ($isWarga) {
                        $q->select([
                            'feedback_droping_air.id',
                            'feedback_droping_air.id_laporan_droping',
                            'feedback_droping_air.id_validator',
                            'feedback_droping_air.jenis_feedback',
                            'feedback_droping_air.pesan_feedback',
                            'feedback_droping_air.volume_air',
                            'feedback_droping_air.created_at',
                        ]);
                    }
                },
                'latestFeedback.admin:id,nama_panjang',
                'latestSurvei' => function ($q): void {
                    $q->select([
                        'survei_droping_air.id',
                        'survei_droping_air.id_laporan_droping',
                        'survei_droping_air.id_petugas',
                        'survei_droping_air.tanggal_survei',
                        'survei_droping_air.kondisi_lapangan',
                        'survei_droping_air.rekomendasi_volume_air',
                        'survei_droping_air.dokumentasi',
                        'survei_droping_air.created_at',
                    ]);
                },
                'latestSurvei.petugas:id,nama_panjang',
            ])
            ->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'));

        if ($user && $user->isWarga()) {
            $query->where('id_user', $user->id);
        } elseif ($user && $user->isPetugas()) {
            $query->assignedToPetugas($user->id);
        }

        if ($request->filled('status')) {
            $query->where('id_status_pengaduan', $request->input('status'));
        }

        if ($request->filled('tujuan')) {
            $query->where('id_tujuan_droping', $request->input('tujuan'));
        }

        if ($request->filled('id_desa')) {
            $query->where('id_desa', $request->input('id_desa'));
        }

        $this->applyTicketIdFilter($query, $request);
        CreatedAtYearFilter::applyFromRequest($query, $request);

        if ($request->filled('id_kecamatan')) {
            $query->where('id_desa', 'like', $request->input('id_kecamatan').'.%');
        }

        $lat = $request->input('latitude') ?? $request->input('lat');
        $lng = $request->input('longitude') ?? $request->input('lng');
        if ($lat !== null && $lng !== null && is_numeric($lat) && is_numeric($lng)) {
            $radiusKm = (float) $request->input('radius_km', 10);
            $radiusMeter = max(100.0, $radiusKm * 1000);
            $query->whereRaw(
                'ST_DWithin(lokasi::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                [(float) $lng, (float) $lat, $radiusMeter]
            );
        }

        $list = $query
            ->orderByDesc('tanggal_pelaporan')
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
            'data' => $list,
        ]);
    }

    /**
     * Detail satu permohonan droping air.
     */
    #[OA\Get(
        path: '/api/v1/laporan-droping-air/{id}',
        summary: 'Detail permohonan droping air',
        description: 'Warga hanya bisa membuka permohonannya sendiri; Petugas hanya bisa membuka permohonan yang ditugaskan kepadanya (404 jika tidak ditemukan atau di luar wewenang).',
        tags: ['Droping Air'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/droping_air_id'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detail permohonan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/LaporanDropingAir'),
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

        $query = LaporanDropingAir::query()
            ->with([
                'pelapor:id,nama_panjang,email,no_hp,alamat',
                $isWarga ? 'timPetugas:id,nama_panjang' : 'timPetugas:id,nama_panjang,email,no_hp',
                'desa:id,id_kecamatan,nama_desa',
                'desa.kecamatan:id,nama_kecamatan',
                'statusPengaduan:id,status_pengaduan',
                'tujuanDroping:id,nama_tujuan',
                $isWarga
                    ? 'feedbacks:id,id_laporan_droping,id_validator,jenis_feedback,pesan_feedback,volume_air,created_at'
                    : 'feedbacks',
                'feedbacks.admin:id,nama_panjang',
                'surveiLapangan' => function ($q): void {
                    $q->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'));
                },
                'surveiLapangan.petugas:id,nama_panjang',
            ])
            ->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'));

        $query->where('id', $id);

        if ($user && $user->isWarga()) {
            $query->where('id_user', $user->id);
        } elseif ($user && $user->isPetugas()) {
            $query->assignedToPetugas($user->id);
        }

        $laporan = $query->firstOrFail();

        $laporan->lokasi_parsed = $laporan->lokasi_geojson
            ? json_decode($laporan->lokasi_geojson, true)
            : null;
        unset($laporan->lokasi_geojson);

        if ($laporan->relationLoaded('surveiLapangan')) {
            $laporan->surveiLapangan->each(static function ($survei): void {
                $survei->lokasi_parsed = $survei->lokasi_geojson
                    ? json_decode($survei->lokasi_geojson, true)
                    : null;
                unset($survei->lokasi_geojson);
            });
        }

        return response()->json([
            'success' => true,
            'data' => $laporan,
        ]);
    }

    /**
     * Admin BPBD atau Super Admin memberikan verifikasi dan disposisi armada droping air.
     */
    #[OA\Post(
        path: '/api/v1/laporan-droping-air/{id}/feedback',
        summary: 'Verifikasi permohonan droping air (Admin BPBD)',
        description: 'Khusus peran Admin BPBD (`adm`); peran lain termasuk `sadm`, `ptg`, dan `wrg` ditolak `403`. Nilai `volume_air` yang disetujui disimpan ke `feedback_droping_air.volume_air`.',
        tags: ['Droping Air'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/droping_air_id'),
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
                            new OA\Property(property: 'jenis_feedback', type: 'string', enum: ['diterima', 'ditolak', 'selesai'], example: 'diterima'),
                            new OA\Property(property: 'pesan_feedback', type: 'string', example: 'Armada dikerahkan besok pagi pukul 08.00.'),
                            new OA\Property(property: 'volume_air', type: 'number', format: 'float', minimum: 1, nullable: true, example: 5000),
                            new OA\Property(property: 'petugas_ids', type: 'array', minItems: 2, nullable: true, example: ['PTG2611000001', 'PTG2611000002'], description: 'Opsional; bila dikirim saat diterima, wajib minimal 2 ID petugas lapangan (ptg).', items: new OA\Items(type: 'string', example: 'PTG2611000001')),
                            new OA\Property(property: 'lampiran', type: 'array', maxItems: 3, nullable: true, description: 'PDF/JPEG/PNG/WebP maksimal 5 MB.', items: new OA\Items(type: 'string', format: 'binary')),
                        ],
                    ),
                ),
                new OA\JsonContent(
                    required: ['jenis_feedback', 'pesan_feedback'],
                    properties: [
                        new OA\Property(property: 'jenis_feedback', type: 'string', enum: ['diterima', 'ditolak', 'selesai'], example: 'diterima'),
                        new OA\Property(property: 'pesan_feedback', type: 'string', example: 'Armada dikerahkan besok pagi pukul 08.00.'),
                        new OA\Property(property: 'volume_air', type: 'number', format: 'float', minimum: 1, nullable: true, example: 5000),
                        new OA\Property(property: 'petugas_ids', type: 'array', minItems: 2, nullable: true, example: ['PTG2611000001', 'PTG2611000002'], description: 'Opsional; bila dikirim saat diterima, wajib minimal 2 ID petugas lapangan (ptg).', items: new OA\Items(type: 'string', example: 'PTG2611000001')),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Verifikasi berhasil disimpan dan status permohonan diperbarui.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: "Verifikasi permohonan droping air berhasil disimpan dengan status 'SP02'."),
                        new OA\Property(property: 'data', type: 'object', properties: [
                            new OA\Property(property: 'feedback', ref: '#/components/schemas/FeedbackDropingAir'),
                            new OA\Property(property: 'status_laporan', type: 'string', example: 'SP02'),
                        ]),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(
                response: 403,
                description: 'Akses ditolak: Hanya Admin BPBD (adm) yang dapat memverifikasi dan menyetujui volume droping air.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function berikanFeedback(StoreFeedbackDropingAirRequest $request, string $id): JsonResponse
    {
        $admin = $request->user();
        $laporan = LaporanDropingAir::findOrFail($id);

        $uploadedLampiran = $request->hasFile('lampiran') ? $request->file('lampiran') : [];
        $result = $this->dropingAirService->berikanFeedback($laporan, $request->validated(), $admin, $uploadedLampiran);
        $result['feedback']->load(['admin:id,nama_panjang']);

        return response()->json([
            'success' => true,
            'message' => "Verifikasi permohonan droping air berhasil disimpan dengan status '{$result['status_laporan']}'.",
            'data' => $result,
        ], 201);
    }

    /**
     * Admin menugaskan tim petugas lapangan untuk distribusi bantuan droping air.
     */
    #[OA\Post(
        path: '/api/v1/laporan-droping-air/{id}/tugaskan',
        summary: 'Tugaskan tim petugas lapangan ke permohonan droping air (Admin)',
        description: 'Hanya peran `adm` atau `sadm` yang berhak menugaskan petugas. Mengganti (replace/sync) seluruh anggota tim pada permohonan dengan minimal 2 petugas ber-role `ptg`. Aksi ini dicatat ke log audit admin.',
        tags: ['Droping Air'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/droping_air_id'),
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
                description: 'Tim petugas lapangan berhasil ditugaskan ke permohonan droping air.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Tim petugas (Budi Santoso, Agus Pratama) berhasil ditugaskan ke permohonan droping air ini.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/LaporanDropingAir'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function tugaskanPetugas(TugaskanPetugasDropingAirRequest $request, string $id): JsonResponse
    {
        $admin = $request->user();
        $laporan = LaporanDropingAir::findOrFail($id);
        $petugasIds = $request->validated('petugas_ids');

        $laporan = $this->dropingAirService->tugaskanPetugas($laporan, $petugasIds, $admin);
        $laporan->load([
            'pelapor:id,nama_panjang,email,no_hp',
            'timPetugas:id,nama_panjang,email,no_hp',
            'desa:id,id_kecamatan,nama_desa',
            'desa.kecamatan:id,nama_kecamatan',
            'statusPengaduan:id,status_pengaduan',
            'tujuanDroping:id,nama_tujuan',
        ]);
        $petugasNames = $laporan->timPetugas->pluck('nama_panjang')->implode(', ');

        return response()->json([
            'success' => true,
            'message' => "Tim petugas ({$petugasNames}) berhasil ditugaskan ke permohonan droping air ini.",
            'data' => $laporan,
        ]);
    }

    /**
     * Petugas lapangan (atau Admin BPBD) mengisi hasil survei pada permohonan droping air.
     */
    #[OA\Post(
        path: '/api/v1/laporan-droping-air/{id}/survei',
        summary: 'Simpan hasil survei droping air (Petugas)',
        description: 'Hanya Petugas Lapangan anggota tim (`tim_petugas`) atau Admin BPBD (`adm`); peran lain termasuk `sadm` dan `wrg` mendapat 403. Permohonan harus berstatus `SP02` (sudah disetujui awal) dan maksimal 1 hasil survei per permohonan (submit ganda ditolak 422).',
        tags: ['Droping Air'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/droping_air_id'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        required: ['kondisi_lapangan', 'hasil_survei'],
                        properties: [
                            new OA\Property(property: 'tanggal_survei', type: 'string', format: 'date', nullable: true, example: '2026-12-11'),
                            new OA\Property(property: 'kondisi_lapangan', type: 'string', maxLength: 100, example: 'Akses truk tangki 5.000L lancar, tandon siap diisi.'),
                            new OA\Property(property: 'hasil_survei', type: 'string', example: 'Terdapat 45 KK terdampak di RT 02, kapasitas tandon komunal 4.000 liter.'),
                            new OA\Property(property: 'rekomendasi_volume_air', type: 'number', format: 'float', minimum: 0, nullable: true, example: 4000, description: 'Rekomendasi volume air (liter) dari petugas untuk ACC Admin.'),
                            new OA\Property(property: 'rekomendasi', type: 'string', nullable: true, example: 'Segera kirim 1 armada tangki 4.000 liter.'),
                            new OA\Property(property: 'dokumentasi', type: 'string', format: 'binary', nullable: true, description: 'PDF, JPG/JPEG, PNG, WebP, AVIF, GIF, BMP, atau HEIC/HEIF maksimal 5 MB (gambar otomatis dikompresi).'),
                            new OA\Property(property: 'lokasi', type: 'string', nullable: true, example: '{"type":"Point","coordinates":[113.7020,-8.1686]}'),
                        ],
                    ),
                ),
                new OA\JsonContent(
                    required: ['kondisi_lapangan', 'hasil_survei'],
                    properties: [
                        new OA\Property(property: 'tanggal_survei', type: 'string', format: 'date', nullable: true, example: '2026-12-11'),
                        new OA\Property(property: 'kondisi_lapangan', type: 'string', maxLength: 100, example: 'Akses truk tangki 5.000L lancar, tandon siap diisi.'),
                        new OA\Property(property: 'hasil_survei', type: 'string', example: 'Terdapat 45 KK terdampak di RT 02, kapasitas tandon komunal 4.000 liter.'),
                        new OA\Property(property: 'rekomendasi_volume_air', type: 'number', format: 'float', minimum: 0, nullable: true, example: 4000),
                        new OA\Property(property: 'rekomendasi', type: 'string', nullable: true, example: 'Segera kirim 1 armada tangki 4.000 liter.'),
                        new OA\Property(property: 'lokasi', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Hasil survei droping air berhasil disimpan.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Hasil survei droping air berhasil disimpan.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/SurveiDropingAir'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function simpanSurvei(StoreSurveiDropingAirRequest $request, string $id): JsonResponse
    {
        $petugas = $request->user();
        $laporan = LaporanDropingAir::findOrFail($id);

        if ($petugas && $petugas->isPetugas() && ! $laporan->isAssignedToPetugas($petugas)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki hak akses untuk mensurvei permohonan droping air ini karena tidak ditugaskan kepada Anda.',
            ], 403);
        }

        $survei = $this->dropingAirService->simpanSurvei(
            $laporan,
            $request->validated(),
            $petugas,
            $request->hasFile('dokumentasi') ? $request->file('dokumentasi') : null,
        );

        $surveiData = $survei->newQuery()
            ->with(['petugas:id,nama_panjang'])
            ->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'))
            ->findOrFail($survei->id);
        $surveiData->lokasi_parsed = $surveiData->lokasi_geojson
            ? json_decode($surveiData->lokasi_geojson, true)
            : null;
        unset($surveiData->lokasi_geojson);

        return response()->json([
            'success' => true,
            'message' => 'Hasil survei droping air berhasil disimpan.',
            'data' => $surveiData,
        ], 201);
    }

    /**
     * Master Data: Daftar Tujuan Droping Air (TDA01, TDA02, TDA03, TDA04).
     */
    #[OA\Get(
        path: '/api/v1/tujuan-droping-air',
        summary: 'Daftar tujuan droping air (publik)',
        description: 'Master data statis untuk mengisi pilihan saat mengajukan permohonan.',
        tags: ['Droping Air'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Daftar tujuan (TDA01, TDA02, TDA03, TDA04)',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/TujuanDropingAir')),
                    ],
                ),
            ),
        ],
    )]
    public function daftarTujuan(): JsonResponse
    {
        $tujuan = Cache::remember('master:tujuan-droping', 86400, function () {
            return TujuanDropingAir::query()->orderBy('id')->get();
        });

        return response()->json([
            'success' => true,
            'data' => $tujuan,
        ]);
    }

    /**
     * Master Data: Daftar Status Pengaduan (SP01, SP02, SP03, SP04).
     */
    #[OA\Get(
        path: '/api/v1/status-pengaduan',
        summary: 'Daftar status pengaduan (publik)',
        description: 'Master data status untuk badge status pada frontend.',
        tags: ['Droping Air'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Daftar status (SP01, SP02, SP03, SP04)',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/StatusPengaduan')),
                    ],
                ),
            ),
        ],
    )]
    public function daftarStatus(): JsonResponse
    {
        $status = Cache::remember('master:status-pengaduan', 86400, function () {
            return StatusPengaduan::query()->orderBy('id')->get();
        });

        return response()->json([
            'success' => true,
            'data' => $status,
        ]);
    }

    /**
     * Rekap total volume air droping yang telah di-ACC Admin (SP02 & SP03).
     */
    #[OA\Get(
        path: '/api/v1/laporan-droping-air/rekap-volume',
        summary: 'Rekap total volume air droping yang di-ACC Admin',
        description: 'Hanya dapat diakses Admin BPBD (`adm`) dan Super Admin (`sadm`). Mengakumulasi `volume_air` yang disetujui pada feedback ACC terbaru (fallback ke volume pengajuan awal) untuk permohonan berstatus `SP02` dan `SP03`.',
        tags: ['Droping Air'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/tahun_filter'),
            new OA\Parameter(ref: '#/components/parameters/id_kecamatan_filter'),
            new OA\Parameter(ref: '#/components/parameters/tujuan_filter'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Rekapitulasi volume air berhasil dihitung',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'object', properties: [
                            new OA\Property(property: 'total_permohonan', type: 'integer', example: 3),
                            new OA\Property(property: 'total_volume_diajukan', type: 'number', format: 'float', example: 18000),
                            new OA\Property(property: 'total_volume_disetujui', type: 'number', format: 'float', example: 16500),
                            new OA\Property(property: 'rincian_status', type: 'object'),
                            new OA\Property(property: 'rincian_tujuan', type: 'array', items: new OA\Items(type: 'object')),
                        ]),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
        ],
    )]
    public function rekapVolume(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || ! $user->hasAdminAccess()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Hanya Admin BPBD atau Super Admin yang dapat melihat rekap volume air.',
            ], 403);
        }

        $tahun = CreatedAtYearFilter::parseFromRequest($request);
        $idKecamatan = $request->query('id_kecamatan');
        $idTujuan = $request->query('tujuan') ?? $request->query('id_tujuan_droping');

        $rekap = $this->dropingAirService->rekapVolumeAir(
            $tahun,
            is_string($idKecamatan) && $idKecamatan !== '' ? $idKecamatan : null,
            is_string($idTujuan) && $idTujuan !== '' ? $idTujuan : null,
        );

        return response()->json([
            'success' => true,
            'data' => $rekap,
        ]);
    }
}
