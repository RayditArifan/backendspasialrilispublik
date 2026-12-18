<?php

namespace Modules\MasterData\Http\Controllers\WebGIS;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\MasterData\Http\Requests\StoreKatalogRequest;
use Modules\MasterData\Http\Requests\UpdateKatalogRequest;
use Modules\MasterData\Http\Resources\KatalogResource;
use Modules\MasterData\Services\KatalogDataService;
use OpenApi\Attributes as OA;

class KatalogDataController extends Controller
{
    public function __construct(
        protected KatalogDataService $katalogService
    ) {}

    /**
     * Menampilkan daftar dataset katalog data spasial.
     */
    #[OA\Get(
        path: '/api/v1/katalog',
        summary: 'Daftar katalog data spasial',
        description: 'Menampilkan daftar katalog dataset spasial dari database (beserta 6 dataset resmi JANGKAR). Mendukung filter `kategori` dan pencarian `search`.',
        tags: ['Katalog Data Spasial'],
        parameters: [
            new OA\Parameter(
                name: 'kategori',
                in: 'query',
                required: false,
                description: 'Filter dataset berdasarkan kategori (misal: `Batas Wilayah`, `Sumber Daya Air`, `Analisis Bencana`, `Kegiatan Mitigasi`, `Umum`).',
                schema: new OA\Schema(type: 'string')
            ),
            new OA\Parameter(
                name: 'search',
                in: 'query',
                required: false,
                description: 'Cari dataset berdasarkan kata kunci judul, deskripsi, atau slug.',
                schema: new OA\Schema(type: 'string')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Daftar katalog data spasial berhasil dimuat',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Daftar katalog data spasial berhasil dimuat.'),
                        new OA\Property(property: 'total', type: 'integer', example: 6),
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/KatalogItem')
                        ),
                    ]
                )
            ),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $kategori = $request->query('kategori');
        $search = $request->query('search');

        $datasets = $this->katalogService->getDaftarKatalog($kategori, $search);

        return response()->json([
            'success' => true,
            'message' => 'Daftar katalog data spasial berhasil dimuat.',
            'total' => count($datasets),
            'data' => KatalogResource::collection(collect($datasets)),
        ]);
    }

    /**
     * Menampilkan detail satu item katalog berdasarkan ID atau slug.
     */
    #[OA\Get(
        path: '/api/v1/katalog/{id}',
        summary: 'Detail satu item katalog',
        description: 'Mengambil detail item katalog berdasarkan `id` atau `slug`.',
        tags: ['Katalog Data Spasial'],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID atau slug katalog (contoh: `katalog-embung` atau `embung`).',
                schema: new OA\Schema(type: 'string', example: 'katalog-embung')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Detail katalog ditemukan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', ref: '#/components/schemas/KatalogItem'),
                    ]
                )
            ),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function show(string $id): JsonResponse
    {
        $item = $this->katalogService->getDetailKatalog($id);
        if (! $item) {
            return response()->json([
                'success' => false,
                'message' => 'Data katalog tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new KatalogResource($item),
        ]);
    }

    /**
     * Membuat item katalog baru (Admin BPBD & Super Admin).
     */
    #[OA\Post(
        path: '/api/v1/katalog',
        summary: 'Tambah item katalog (Admin / Super Admin)',
        description: 'Hanya dapat diakses oleh peran `adm` dan `sadm`. Mendukung `multipart/form-data` untuk unggah `gambar` (JPG/PNG/WebP maks 5 MB, otomatis dikonversi ke WebP) atau `application/json`.',
        tags: ['Katalog Data Spasial'],
        security: [['sanctum' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        required: ['judul', 'deskripsi'],
                        properties: [
                            new OA\Property(property: 'judul', type: 'string', example: 'Peta Rawan Kekeringan 2026'),
                            new OA\Property(property: 'deskripsi', type: 'string', example: 'Dataset sebaran zona kerentanan kekeringan Kabupaten Jember tahun 2026.'),
                            new OA\Property(property: 'kategori', type: 'string', nullable: true, example: 'Analisis Bencana'),
                            new OA\Property(property: 'slug', type: 'string', nullable: true, example: 'peta-rawan-kekeringan-2026'),
                            new OA\Property(property: 'tipe_geometri', type: 'string', nullable: true, example: 'Polygon'),
                            new OA\Property(property: 'layer_key', type: 'string', nullable: true, example: 'rawan-kekeringan-2026'),
                            new OA\Property(property: 'geojson_endpoint', type: 'string', nullable: true, example: '/api/v1/peta/sebaran-kekeringan'),
                            new OA\Property(property: 'gambar', type: 'string', format: 'binary', nullable: true, description: 'Gambar thumbnail/ilustrasi (JPG/PNG/WebP maks 5 MB).'),
                        ],
                    ),
                ),
                new OA\JsonContent(
                    required: ['judul', 'deskripsi'],
                    properties: [
                        new OA\Property(property: 'judul', type: 'string', example: 'Peta Rawan Kekeringan 2026'),
                        new OA\Property(property: 'deskripsi', type: 'string', example: 'Dataset sebaran zona kerentanan kekeringan Kabupaten Jember tahun 2026.'),
                        new OA\Property(property: 'kategori', type: 'string', nullable: true, example: 'Analisis Bencana'),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Katalog berhasil dibuat',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Item katalog berhasil ditambahkan.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/KatalogItem'),
                    ]
                )
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function store(StoreKatalogRequest $request): JsonResponse
    {
        $gambar = $request->hasFile('gambar') ? $request->file('gambar') : null;
        $created = $this->katalogService->createKatalog($request->validated(), $gambar);

        return response()->json([
            'success' => true,
            'message' => 'Item katalog berhasil ditambahkan.',
            'data' => new KatalogResource($created),
        ], 201);
    }

    /**
     * Memperbarui item katalog (Admin BPBD & Super Admin).
     */
    #[OA\Put(
        path: '/api/v1/katalog/{id}',
        summary: 'Perbarui item katalog (Admin / Super Admin)',
        description: 'Hanya dapat diakses oleh peran `adm` dan `sadm`. Untuk unggah file `gambar` baru lewat form-data di browser/Postman, kirim `POST` ke endpoint yang sama dengan field `_method=PUT`.',
        tags: ['Katalog Data Spasial'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID atau slug item katalog.',
                schema: new OA\Schema(type: 'string', example: 'katalog-embung')
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        properties: [
                            new OA\Property(property: 'judul', type: 'string', example: 'Data Embung Terbarukan'),
                            new OA\Property(property: 'deskripsi', type: 'string', example: 'Deskripsi terbaru katalog embung Kabupaten Jember.'),
                            new OA\Property(property: 'kategori', type: 'string', nullable: true, example: 'Sumber Daya Air'),
                            new OA\Property(property: 'gambar', type: 'string', format: 'binary', nullable: true),
                        ],
                    ),
                ),
                new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'judul', type: 'string', example: 'Data Embung Terbarukan'),
                        new OA\Property(property: 'deskripsi', type: 'string', example: 'Deskripsi terbaru katalog embung Kabupaten Jember.'),
                        new OA\Property(property: 'kategori', type: 'string', nullable: true, example: 'Sumber Daya Air'),
                    ],
                ),
            ],
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Item katalog berhasil diperbarui',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Item katalog berhasil diperbarui.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/KatalogItem'),
                    ]
                )
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function update(UpdateKatalogRequest $request, string $id): JsonResponse
    {
        $gambar = $request->hasFile('gambar') ? $request->file('gambar') : null;
        $updated = $this->katalogService->updateKatalog($id, $request->validated(), $gambar);

        if (! $updated) {
            return response()->json([
                'success' => false,
                'message' => 'Data katalog tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Item katalog berhasil diperbarui.',
            'data' => new KatalogResource($updated),
        ]);
    }

    /**
     * Menghapus item katalog (Admin BPBD & Super Admin).
     */
    #[OA\Delete(
        path: '/api/v1/katalog/{id}',
        summary: 'Hapus item katalog (Admin / Super Admin)',
        description: 'Hanya dapat diakses oleh peran `adm` dan `sadm`. Menghapus item katalog secara soft delete beserta file gambar upload terkait.',
        tags: ['Katalog Data Spasial'],
        security: [['sanctum' => []]],
        parameters: [
            new OA\Parameter(
                name: 'id',
                in: 'path',
                required: true,
                description: 'ID atau slug item katalog.',
                schema: new OA\Schema(type: 'string', example: 'katalog-embung')
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Item katalog berhasil dihapus', content: new OA\JsonContent(ref: '#/components/schemas/ActionSuccess')),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function destroy(string $id): JsonResponse
    {
        $deleted = $this->katalogService->deleteKatalog($id);
        if (! $deleted) {
            return response()->json([
                'success' => false,
                'message' => 'Data katalog tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Item katalog berhasil dihapus.',
        ]);
    }
}
