<?php

namespace Modules\Laporan\Http\Controllers\Kekeringan;

use App\Http\Controllers\Controller;
use App\Support\CreatedAtYearFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Models\User;
use Modules\Laporan\Http\Controllers\Concerns\FiltersLaporanById;
use Modules\Laporan\Http\Requests\Kekeringan\StoreFeedbackKekeringanRequest;
use Modules\Laporan\Http\Requests\Kekeringan\StoreLaporanKekeringanRequest;
use Modules\Laporan\Http\Requests\Kekeringan\TugaskanPetugasRequest;
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use Modules\Laporan\Services\KekeringanService;
use OpenApi\Attributes as OA;

class LaporanKekeringanController extends Controller
{
    use FiltersLaporanById;

    public function __construct(
        protected KekeringanService $kekeringanService,
    ) {}

    /**
     * Warga / Tamu membuat laporan kekeringan baru.
     */
    #[OA\Post(
        path: '/api/v1/laporan-kekeringan',
        summary: 'Kirim laporan kekeringan (boleh tanpa login)',
        description: 'Endpoint PUBLIK dengan autentikasi opsional. Bila dikirim tanpa token, `nama_pelapor` dan `kontak_pelapor` WAJIB. Bila login (Authorize di Swagger UI), keduanya diisi otomatis dari profil. Minimal 1 file `foto` (JPG/PNG/WebP maks. 100 KB per file, maks. 5 file) atau minimal 1 `foto_url` WAJIB disertakan.',
        tags: ['Laporan Kekeringan'],
        security: [['sanctum' => []], []],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Kirim `multipart/form-data` bila mengunggah file `foto`, atau `application/json` (dengan `foto_url`).',
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        required: ['deskripsi', 'foto'],
                        properties: [
                            new OA\Property(property: 'deskripsi', type: 'string', example: 'Sumur warga mengering sejak dua minggu terakhir, kebutuhan air bersih mendesak.'),
                            new OA\Property(property: 'nama_pelapor', type: 'string', maxLength: 100, nullable: true, example: 'Siti Aminah'),
                            new OA\Property(property: 'kontak_pelapor', type: 'string', maxLength: 13, nullable: true, example: '081234567892'),
                            new OA\Property(property: 'id_desa', type: 'string', nullable: true, description: 'Opsional. Kosongkan agar terdeteksi otomatis dari koordinat; contoh kode PUM untuk (-8.1724, 113.7001): `35.09.19.1006` (Kepatihan).'),
                            new OA\Property(property: 'latitude', type: 'number', format: 'float', nullable: true, example: -8.1724),
                            new OA\Property(property: 'longitude', type: 'number', format: 'float', nullable: true, example: 113.7001),
                            new OA\Property(property: 'alamat_lokasi', type: 'string', nullable: true, example: 'Dusun Krajan RT 02 / RW 05'),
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
                        new OA\Property(property: 'deskripsi', type: 'string', example: 'Sumur warga mengering sejak dua minggu terakhir, kebutuhan air bersih mendesak.'),
                        new OA\Property(property: 'nama_pelapor', type: 'string', maxLength: 100, nullable: true, example: 'Siti Aminah'),
                        new OA\Property(property: 'kontak_pelapor', type: 'string', maxLength: 13, nullable: true, example: '081234567892'),
                        new OA\Property(property: 'id_desa', type: 'string', nullable: true, example: null, description: 'Opsional (`null` = deteksi otomatis dari `lokasi`; untuk `[113.7020, -8.1686]` adalah `35.09.20.1006`).'),
                        new OA\Property(property: 'lokasi', ref: '#/components/schemas/GeoJsonPoint', nullable: true),
                        new OA\Property(property: 'alamat_lokasi', type: 'string', nullable: true, example: 'Dusun Krajan RT 02 / RW 05'),
                        new OA\Property(property: 'foto_url', type: 'array', minItems: 1, maxItems: 5, description: 'Wajib minimal 1 URL foto eksternal (maksimal 5 URL, panjang maksimal 100 karakter per URL) jika tidak mengunggah file `foto`.', items: new OA\Items(type: 'string', format: 'uri', maxLength: 100), example: ['https://example.com/bukti-kekeringan.webp']),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Laporan kekeringan berhasil dikirim dan menunggu review admin.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Laporan kekeringan berhasil dikirim dan menunggu review admin.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/LaporanKekeringan'),
                    ],
                ),
            ),
            new OA\Response(
                response: 422,
                description: 'Validasi gagal, atau desa tidak dapat ditentukan dari koordinat (di luar wilayah Jember).',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    public function buatLaporan(StoreLaporanKekeringanRequest $request): JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();
        $validated = $request->validated();

        $idDesa = $this->kekeringanService->resolveDesaId($validated['id_desa'] ?? null, $validated['lokasi'] ?? null);

        if (! $idDesa) {
            return response()->json([
                'success' => false,
                'message' => sprintf(
                    'Tidak dapat menentukan desa. Pastikan id_desa diisi atau koordinat lokasi berada dalam wilayah Kabupaten Jember (radius perkiraan %d meter).',
                    (int) round($this->kekeringanService->radiusPerkiraanMeter()),
                ),
            ], 422);
        }

        $validated['id_desa'] = $idDesa;
        $uploadedFotos = $request->hasFile('foto') ? $request->file('foto') : [];

        $laporan = $this->kekeringanService->buatLaporan($validated, $user, $uploadedFotos);

        $statusSql = LaporanKekeringan::statusLaporanCaseSql('laporan_kekeringan');

        // Reload dengan ST_AsGeoJSON + status SQL agar konsisten dengan endpoint detail tanpa query N+1
        $laporan = LaporanKekeringan::query()
            ->with(['desa:id,nama_desa'])
            ->select(
                'laporan_kekeringan.*',
                DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'),
                DB::raw("({$statusSql}) as status_laporan")
            )
            ->findOrFail($laporan->id);

        $laporan->lokasi_parsed = $laporan->lokasi_geojson
            ? json_decode($laporan->lokasi_geojson, true)
            : null;
        unset($laporan->lokasi_geojson);
        $laporan->status_efektif = $laporan->status_laporan;

        return response()->json([
            'success' => true,
            'message' => 'Laporan kekeringan berhasil dikirim dan menunggu review admin.',
            'data'    => $laporan,
        ], 201);
    }

    /**
     * List semua laporan kekeringan terpaginasi.
     */
    #[OA\Get(
        path: '/api/v1/laporan-kekeringan',
        summary: 'Daftar laporan kekeringan',
        description: 'Admin dan Super Admin melihat seluruh laporan; Petugas hanya melihat laporan yang ditugaskan kepadanya; Warga hanya melihat laporannya sendiri. Urut `tanggal_pelaporan` menurun.',
        tags: ['Laporan Kekeringan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/nomor_referensi_filter'),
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
                description: 'Daftar laporan terpaginasi. Setiap baris menyertakan `lokasi_parsed` (GeoJSON), `status_laporan`, dan `status_efektif`.',
                content: new OA\JsonContent(ref: '#/components/schemas/PaginatedLaporanKekeringan'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        ],
    )]
    public function daftarLaporan(Request $request): JsonResponse
    {
        $user = $request->user();
        $isWarga = $user && $user->isWarga();
        $statusSql = LaporanKekeringan::statusLaporanCaseSql('laporan_kekeringan');

        $query = LaporanKekeringan::query()
            ->with([
                'pelapor:id,nama_panjang,email,no_hp',
                $isWarga ? 'timPetugas:id,nama_panjang' : 'timPetugas:id,nama_panjang,email,no_hp',
                'desa:id,nama_desa,id_kecamatan',
                'desa.kecamatan:id,nama_kecamatan',
                $isWarga
                    ? 'feedbacks:id,id_laporan,tahap_feedback,jenis_feedback'
                    : 'feedbacks:id,id_laporan,tahap_feedback,jenis_feedback,lampiran',
                'surveiLapangan:id,id_laporan,id_petugas,tanggal_survei,kondisi_kekeringan,hasil_survei,rekomendasi,dokumentasi,created_at',
                'surveiLapangan.petugas:id,nama_panjang',
            ])
            ->select([
                'laporan_kekeringan.*',
                DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'),
                DB::raw("({$statusSql}) as status_laporan"),
            ]);

        if ($isWarga) {
            $query->where('id_user', $user->id);
        } elseif ($user && $user->isPetugas()) {
            $query->assignedToPetugas($user->id);
        }

        if ($request->filled('id_desa')) {
            $query->where('id_desa', $request->id_desa);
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

        $laporanList = $query
            ->orderByDesc('tanggal_pelaporan')
            ->orderByDesc('created_at')
            ->paginate(min($request->integer('per_page', 25), 100))
            ->through(function ($lap) use ($user) {
                $lap->lokasi_parsed = $lap->lokasi_geojson
                    ? json_decode($lap->lokasi_geojson, true)
                    : null;
                unset($lap->lokasi_geojson);
                $lap->status_laporan = $lap->status_laporan;
                $lap->status_efektif = $lap->status_laporan;
                $this->sanitizeLaporanForViewer($lap, $user);

                return $lap;
            });

        return response()->json([
            'success' => true,
            'data'    => $laporanList,
        ]);
    }

    /**
     * Detail satu laporan kekeringan.
     */
    #[OA\Get(
        path: '/api/v1/laporan-kekeringan/{id}',
        summary: 'Detail laporan kekeringan',
        description: 'Menyertakan foto, seluruh feedback beserta lampirannya, dan hasil survei lapangan. ID tiket yang tidak ditemukan menghasilkan 404 (contoh seeded: `KKR261000001`..`KKR261000005`).',
        tags: ['Laporan Kekeringan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/laporan_id'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detail laporan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/LaporanKekeringan'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function detailLaporan(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        $isWarga = $user && $user->isWarga();

        $query = LaporanKekeringan::query()
            ->with([
                'pelapor:id,nama_panjang,email,no_hp',
                $isWarga ? 'timPetugas:id,nama_panjang' : 'timPetugas:id,nama_panjang,email,no_hp',
                'desa:id,nama_desa,id_kecamatan',
                'desa.kecamatan:id,nama_kecamatan',
                'feedbacks.admin:id,nama_panjang',
                'surveiLapangan.petugas:id,nama_panjang',
            ])
            ->select('*', DB::raw('ST_AsGeoJSON(lokasi) as lokasi_geojson'));

        if ($user && $user->isPetugas()) {
            $query->assignedToPetugas($user->id);
        }

        $query->where('id', $id);

        $laporan = $query->firstOrFail();

        $laporan->lokasi_parsed = $laporan->lokasi_geojson
            ? json_decode($laporan->lokasi_geojson, true)
            : null;
        unset($laporan->lokasi_geojson);
        $laporan->status_laporan = $laporan->status_laporan;
        $laporan->status_efektif = $laporan->status_laporan;
        $this->sanitizeLaporanForViewer($laporan, $user);

        return response()->json([
            'success' => true,
            'data'    => $laporan,
        ]);
    }

    /**
     * Sembunyikan informasi kontak sensitif dan lampiran surat tugas internal dari akun warga.
     */
    private function sanitizeLaporanForViewer(LaporanKekeringan $laporan, ?User $viewer): void
    {
        if (! $viewer || ! $viewer->isWarga()) {
            return;
        }

        if ($laporan->relationLoaded('timPetugas')) {
            $laporan->timPetugas->each->makeHidden(['email', 'no_hp']);
        }

        if ($laporan->relationLoaded('feedbacks')) {
            $laporan->feedbacks->each(static function ($feedback): void {
                $feedback->makeHidden(['lampiran']);
            });
        }

        if ($laporan->relationLoaded('surveiLapangan')) {
            $laporan->surveiLapangan->each(static function ($survei): void {
                $survei->petugas?->makeHidden(['email', 'no_hp']);
            });
        }

        if ((string) $laporan->id_user !== (string) $viewer->id) {
            $laporan->makeHidden(['kontak_pelapor']);
            $laporan->pelapor?->makeHidden(['email', 'no_hp']);
        }
    }

    /**
     * Admin memberikan feedback (diterima / ditolak) pada laporan.
     */
    #[OA\Post(
        path: '/api/v1/laporan-kekeringan/{id}/feedback',
        summary: 'Verifikasi laporan kekeringan (Admin)',
        description: 'Hanya peran `adm` atau `sadm` yang lolos; peran lain mendapat 403. Tahap `screening_awal` hanya boleh pada laporan berstatus `menunggu` (contoh seeded: `KKR261000004`, `KKR261000005`), sedangkan `keputusan_akhir` setelah ada survei (contoh seeded: `KKR261000001`).',
        tags: ['Laporan Kekeringan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID tiket laporan kekeringan (`KKR261000004` berstatus `menunggu` siap untuk `screening_awal`; `KKR261000001` berstatus `dalam_survei` siap untuk `keputusan_akhir`).',
                schema: new OA\Schema(type: 'string', example: 'KKR261000004'),
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Kirim `multipart/form-data` bila menyertakan file `lampiran` (maks 3 file, PDF/JPG/PNG/WebP maks 5 MB), atau `application/json`.',
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        required: ['jenis_feedback', 'pesan_feedback'],
                        properties: [
                            new OA\Property(property: 'tahap_feedback', type: 'string', enum: ['screening_awal', 'keputusan_akhir'], example: 'screening_awal', nullable: true, description: 'Default: screening_awal. Gunakan keputusan_akhir setelah survei lapangan dilakukan.'),
                            new OA\Property(property: 'jenis_feedback', type: 'string', enum: ['diterima', 'ditolak'], example: 'diterima'),
                            new OA\Property(property: 'pesan_feedback', type: 'string', example: 'Laporan valid, survei lapangan dijadwalkan minggu ini.'),
                            new OA\Property(property: 'status_berdasarkan_survei', type: 'string', enum: ['valid', 'tidak_valid'], nullable: true, description: 'Opsional pada tahap keputusan_akhir.'),
                            new OA\Property(property: 'petugas_ids', type: 'array', minItems: 2, nullable: true, example: ['PTG2611000001', 'PTG2611000002'], description: 'Opsional; bila dikirim pada screening_awal diterima, wajib minimal 2 ID petugas lapangan (ptg).', items: new OA\Items(type: 'string', example: 'PTG2611000001')),
                            new OA\Property(property: 'lampiran', type: 'array', maxItems: 3, nullable: true, description: 'PDF/JPEG/PNG/WebP maksimal 5 MB.', items: new OA\Items(type: 'string', format: 'binary')),
                        ],
                    ),
                ),
                new OA\JsonContent(
                    required: ['jenis_feedback', 'pesan_feedback'],
                    properties: [
                        new OA\Property(property: 'tahap_feedback', type: 'string', enum: ['screening_awal', 'keputusan_akhir'], example: 'screening_awal', nullable: true, description: 'Default: screening_awal. Gunakan keputusan_akhir setelah survei lapangan dilakukan.'),
                        new OA\Property(property: 'jenis_feedback', type: 'string', enum: ['diterima', 'ditolak'], example: 'diterima'),
                        new OA\Property(property: 'pesan_feedback', type: 'string', example: 'Laporan valid, survei lapangan dijadwalkan minggu ini.'),
                        new OA\Property(property: 'status_berdasarkan_survei', type: 'string', enum: ['valid', 'tidak_valid'], nullable: true),
                        new OA\Property(property: 'petugas_ids', type: 'array', minItems: 2, nullable: true, example: ['PTG2611000001', 'PTG2611000002'], description: 'Opsional; bila dikirim pada screening_awal diterima, wajib minimal 2 ID petugas lapangan (ptg).', items: new OA\Items(type: 'string', example: 'PTG2611000001')),
                    ],
                    examples: [
                        new OA\Examples(
                            example: 'screening_awal_diterima',
                            summary: 'Screening Awal Diterima + Tim Petugas (gunakan ID KKR261000004)',
                            value: [
                                'tahap_feedback' => 'screening_awal',
                                'jenis_feedback' => 'diterima',
                                'pesan_feedback' => 'Laporan valid, survei lapangan dijadwalkan minggu ini.',
                                'petugas_ids'    => ['PTG2611000001', 'PTG2611000002'],
                            ],
                        ),
                        new OA\Examples(
                            example: 'keputusan_akhir_valid',
                            summary: 'Keputusan Akhir Pasca Survei (gunakan ID KKR261000001)',
                            value: [
                                'tahap_feedback' => 'keputusan_akhir',
                                'jenis_feedback' => 'diterima',
                                'pesan_feedback' => 'Hasil survei valid, bantuan segera disalurkan.',
                                'status_berdasarkan_survei' => 'valid',
                            ],
                        ),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: "Feedback '<jenis_feedback>' berhasil diberikan pada laporan.",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: "Feedback 'diterima' berhasil diberikan pada laporan."),
                        new OA\Property(property: 'data', ref: '#/components/schemas/FeedbackLaporan'),
                    ],
                ),
            ),
            new OA\Response(
                response: 403,
                description: 'Hanya Admin yang berhak memberikan feedback.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function berikanFeedback(StoreFeedbackKekeringanRequest $request, string $id): JsonResponse
    {
        $admin = $request->user();
        $laporan = LaporanKekeringan::findOrFail($id);

        $uploadedLampiran = $request->hasFile('lampiran') ? $request->file('lampiran') : [];
        $feedback = $this->kekeringanService->berikanFeedback($laporan, $request->validated(), $admin, $uploadedLampiran);
        $feedback->load(['admin:id,nama_panjang']);

        return response()->json([
            'success' => true,
            'message' => "Feedback '{$feedback->jenis_feedback}' berhasil diberikan pada laporan.",
            'data'    => $feedback,
        ], 201);
    }

    /**
     * Admin menugaskan tim petugas lapangan untuk melakukan survei.
     */
    #[OA\Post(
        path: '/api/v1/laporan-kekeringan/{id}/tugaskan',
        summary: 'Tugaskan tim petugas lapangan ke laporan kekeringan (Admin)',
        description: 'Hanya peran `adm` atau `sadm` yang berhak menugaskan petugas. Laporan harus berstatus `diterima_awal` atau `dalam_survei` (contoh seeded siap tugas: `KKR261000002`). Mengganti (replace/sync) seluruh anggota tim pada laporan dengan minimal 2 petugas ber-role `ptg`. Aksi ini dicatat ke log audit admin.',
        tags: ['Laporan Kekeringan'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID tiket laporan kekeringan yang sudah lolos screening awal (`KKR261000002` berstatus `diterima_awal`, `KKR261000001` berstatus `dalam_survei`).',
                schema: new OA\Schema(type: 'string', example: 'KKR261000002'),
            ),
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
                description: 'Tim petugas lapangan berhasil ditugaskan.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Tim petugas (Budi Santoso, Agus Pratama) berhasil ditugaskan ke laporan ini.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/LaporanKekeringan'),
                    ],
                ),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function tugaskanPetugas(TugaskanPetugasRequest $request, string $id): JsonResponse
    {
        $admin = $request->user();
        $laporan = LaporanKekeringan::findOrFail($id);
        $petugasIds = $request->validated('petugas_ids');

        $laporan = $this->kekeringanService->tugaskanPetugas($laporan, $petugasIds, $admin);
        $laporan->loadMissing([
            'pelapor:id,nama_panjang,email,no_hp',
            'timPetugas:id,nama_panjang,email,no_hp',
            'desa:id,nama_desa,id_kecamatan',
            'desa.kecamatan:id,nama_kecamatan',
            'feedbacks:id,id_laporan,tahap_feedback,jenis_feedback',
            'surveiLapangan:id,id_laporan',
        ]);
        $laporan->status_efektif = $laporan->status_laporan;
        $petugasNames = $laporan->timPetugas->pluck('nama_panjang')->implode(', ');

        return response()->json([
            'success' => true,
            'message' => "Tim petugas ({$petugasNames}) berhasil ditugaskan ke laporan ini.",
            'data'    => $laporan,
        ]);
    }
}
