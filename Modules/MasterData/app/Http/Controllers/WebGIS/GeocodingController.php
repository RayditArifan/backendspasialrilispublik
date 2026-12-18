<?php

namespace Modules\MasterData\Http\Controllers\WebGIS;

use App\Http\Controllers\Controller;
use App\Services\OsmGeocodingService;
use App\Services\WilayahResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class GeocodingController extends Controller
{
    public function __construct(
        protected OsmGeocodingService $geocodingService,
        protected WilayahResolver $wilayahResolver,
    ) {}

    /**
     * Deteksi alamat dari koordinat (lat, lng) ke rincian alamat yang mudah dipahami.
     */
    #[OA\Get(
        path: '/api/v1/geocode/koordinat-ke-alamat',
        summary: 'Deteksi Alamat dari Titik Koordinat (Publik)',
        description: 'Mengubah titik koordinat (lintang/latitude dan bujur/longitude) menjadi informasi rincian alamat lengkap yang mudah dipahami, meliputi nama jalan, desa/kelurahan, kecamatan, kabupaten, provinsi, hingga kode pos. Terintegrasi dengan batas wilayah resmi Kabupaten Jember dan OpenStreetMap Nominatim. Batas laju: 60 permintaan per menit.',
        tags: ['Geocoding'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/lat'),
            new OA\Parameter(ref: '#/components/parameters/lng'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Informasi alamat berhasil ditemukan.',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Alamat berhasil ditemukan.'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/AlamatKoordinatResult'),
                    ],
                ),
            ),
            new OA\Response(
                response: 404,
                description: 'Gagal mendapatkan informasi alamat dari koordinat.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    public function koordinatKeAlamat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];

        // 1. Resolusi batas wilayah administratif resmi Kabupaten Jember
        $wilayah = null;
        try {
            $wilayah = $this->wilayahResolver->resolve($lat, $lng);
        } catch (\Throwable) {
            // Jika PostGIS mengalami kendala sementara, tetap lanjutkan ke OSM
        }

        // 2. Ambil data jalan, kode pos, dan nama tempat dari OpenStreetMap Nominatim
        $osm = $this->geocodingService->reverseGeocode($lat, $lng);

        // Jika baik wilayah lokal maupun OSM tidak membuahkan hasil, kembalikan 404
        if (! $wilayah && ! $osm) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mendapatkan informasi alamat dari koordinat yang diberikan.',
            ], 404);
        }

        // 3. Gabungkan data agar ramah bagi pengguna dan sistem
        $jalan = $osm['jalan'] ?? null;
        $desa = $wilayah['nama_desa'] ?? $osm['desa'] ?? null;
        $idDesa = $wilayah['id_desa'] ?? null;
        $kecamatan = $wilayah['nama_kecamatan'] ?? $osm['kecamatan'] ?? null;
        $idKecamatan = $wilayah['id_kecamatan'] ?? null;
        $kabupatenKota = $wilayah ? 'Kabupaten Jember' : ($osm['kabupaten_kota'] ?? null);
        $provinsi = $osm['provinsi'] ?? 'Jawa Timur';
        $kodePos = $osm['kode_pos'] ?? null;

        // Susun alamat lengkap yang manusiawi dan berurutan
        $alamatParts = array_filter([
            $jalan,
            $desa,
            $kecamatan ? "Kecamatan {$kecamatan}" : null,
            $kabupatenKota,
            $provinsi ? ($kodePos ? "{$provinsi} {$kodePos}" : $provinsi) : null,
            'Indonesia',
        ]);

        $alamatLengkap = ! empty($alamatParts)
            ? implode(', ', $alamatParts)
            : ($osm['alamat_lengkap'] ?? 'Alamat tidak diketahui');

        $sumber = match (true) {
            $wilayah && $osm => 'Batas Wilayah Jember & OpenStreetMap',
            $wilayah !== null => 'Batas Wilayah Jember',
            default => 'OpenStreetMap',
        };

        $result = [
            'alamat_lengkap' => $alamatLengkap,
            'jalan' => $jalan,
            'desa' => $desa,
            'id_desa' => $idDesa,
            'kecamatan' => $kecamatan,
            'id_kecamatan' => $idKecamatan,
            'kabupaten_kota' => $kabupatenKota,
            'provinsi' => $provinsi,
            'kode_pos' => $kodePos,
            'koordinat' => [
                'lat' => $lat,
                'lng' => $lng,
            ],
            'sumber' => $sumber,
            'display_name' => $alamatLengkap, // Alias kompatibilitas
        ];

        return response()->json([
            'success' => true,
            'message' => 'Alamat berhasil ditemukan.',
            'data' => $result,
        ]);
    }

    /**
     * Forward geocoding — teks alamat → daftar lokasi.
     */
    #[OA\Get(
        path: '/api/v1/geocode/cari-alamat',
        summary: 'Pencarian Lokasi dari Teks Alamat (Publik)',
        description: 'Forward geocoding ke OpenStreetMap Nominatim. Kata kunci minimal 3 karakter. Batas laju: 60 permintaan per menit.',
        tags: ['Geocoding'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/q_alamat'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Daftar lokasi yang cocok',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/GeocodingResult')),
                    ],
                ),
            ),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        ],
    )]
    public function cariAlamat(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:200'],
        ]);

        $results = $this->geocodingService->search($validated['q']);

        return response()->json([
            'success' => true,
            'data' => $results,
        ]);
    }

    // ── Alias Kompatibilitas ───────────────────────────────────────────
    public function reverse(Request $request): JsonResponse
    {
        return $this->koordinatKeAlamat($request);
    }

    public function search(Request $request): JsonResponse
    {
        return $this->cariAlamat($request);
    }
}
