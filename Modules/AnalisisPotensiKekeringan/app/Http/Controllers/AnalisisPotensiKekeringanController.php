<?php

namespace Modules\AnalisisPotensiKekeringan\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\AnalisisPotensiKekeringan\Http\Resources\AnalisisPotensiKekeringanResource;
use Modules\AnalisisPotensiKekeringan\Models\AnalisisPotensiKekeringan;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalisisPotensiKekeringanController extends Controller
{
    /**
     * Daftar seluruh layer analisis potensi kekeringan yang aktif.
     */
    #[OA\Get(
        path: '/api/v1/analisis-potensi-kekeringan',
        summary: 'Daftar layer analisis potensi kekeringan (publik)',
        description: 'Mengembalikan daftar layer raster hasil klasifikasi Natural Jenks 3 kelas (Rendah, Sedang, Tinggi) beserta URL gambar render ringan, bounding box Leaflet, dan legenda indeks.',
        tags: ['Analisis Potensi Kekeringan'],
        parameters: [
            new OA\Parameter(
                name: 'tahun',
                in: 'query',
                required: false,
                description: 'Filter berdasarkan tahun analisis',
                schema: new OA\Schema(type: 'integer', example: 2026)
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Daftar analisis potensi kekeringan berhasil dimuat'),
        ],
    )]
    public function index(Request $request): JsonResponse
    {
        $query = AnalisisPotensiKekeringan::query()
            ->where('is_active', true)
            ->orderByDesc('tahun')
            ->orderByDesc('id');

        if ($request->filled('tahun')) {
            $query->where('tahun', (int) $request->query('tahun'));
        }

        $items = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar analisis potensi kekeringan berhasil dimuat.',
            'total'   => $items->count(),
            'data'    => AnalisisPotensiKekeringanResource::collection($items),
        ]);
    }

    /**
     * Mengambil layer analisis potensi kekeringan aktif terbaru (default untuk WebGIS).
     */
    #[OA\Get(
        path: '/api/v1/analisis-potensi-kekeringan/aktif',
        summary: 'Layer aktif terbaru analisis potensi kekeringan (publik)',
        description: 'Mengembalikan satu layer aktif terbaru beserta bounds Leaflet, URL gambar PNG transparan, dan legenda 3 kelas Natural Jenks.',
        tags: ['Analisis Potensi Kekeringan'],
        responses: [
            new OA\Response(response: 200, description: 'Layer aktif berhasil dimuat'),
            new OA\Response(response: 404, description: 'Belum ada layer analisis potensi kekeringan yang aktif'),
        ],
    )]
    public function aktif(): JsonResponse
    {
        $item = AnalisisPotensiKekeringan::query()
            ->where('is_active', true)
            ->orderByDesc('tahun')
            ->orderByDesc('id')
            ->first();

        if (! $item) {
            return response()->json([
                'success' => false,
                'message' => 'Data analisis potensi kekeringan belum tersedia.',
                'data'    => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Data analisis potensi kekeringan berhasil dimuat.',
            'data'    => new AnalisisPotensiKekeringanResource($item),
        ]);
    }

    /**
     * Detail layer analisis potensi kekeringan berdasarkan kode atau ID.
     */
    public function show(string $kode): JsonResponse
    {
        $item = $this->findByKodeOrId($kode);

        if (! $item) {
            return response()->json([
                'success' => false,
                'message' => 'Layer analisis potensi kekeringan tidak ditemukan.',
                'data'    => null,
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail analisis potensi kekeringan berhasil dimuat.',
            'data'    => new AnalisisPotensiKekeringanResource($item),
        ]);
    }

    /**
     * Menyajikan gambar PNG transparan hasil render raster untuk Leaflet ImageOverlay.
     */
    public function image(string $kode): StreamedResponse|BinaryFileResponse|JsonResponse
    {
        $item = $this->findByKodeOrId($kode);

        if (! $item || ! Storage::disk('public')->exists($item->image_path)) {
            return response()->json([
                'success' => false,
                'message' => 'Gambar overlay potensi kekeringan tidak ditemukan.',
            ], 404);
        }

        return Storage::disk('public')->response(
            $item->image_path,
            basename($item->image_path),
            [
                'Content-Type'  => 'image/png',
                'Cache-Control' => 'public, max-age=86400',
            ]
        );
    }

    private function findByKodeOrId(string $kode): ?AnalisisPotensiKekeringan
    {
        return AnalisisPotensiKekeringan::query()
            ->where('kode', $kode)
            ->when(ctype_digit($kode), fn ($q) => $q->orWhere('id', (int) $kode))
            ->first();
    }
}
