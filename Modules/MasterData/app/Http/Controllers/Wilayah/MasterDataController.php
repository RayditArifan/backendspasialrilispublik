<?php

namespace Modules\MasterData\Http\Controllers\Wilayah;

use App\Http\Controllers\Controller;
use App\Services\WilayahResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\MasterData\Models\Desa;
use OpenApi\Attributes as OA;

class MasterDataController extends Controller
{
    public function __construct(
        protected WilayahResolver $wilayahResolver,
    ) {}

    #[OA\Get(
        path: '/api/v1/desa',
        summary: 'Daftar desa (publik)',
        description: 'Daftar desa di Kabupaten Jember beserta kecamatannya, diurutkan berdasarkan nama desa. Dipakai frontend untuk mengisi pilihan wilayah.',
        tags: ['Master Data Wilayah'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/per_page'),
            new OA\Parameter(ref: '#/components/parameters/page'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Daftar desa terpaginasi (248 baris setelah seeder dijalankan).',
                content: new OA\JsonContent(ref: '#/components/schemas/PaginatedDesa'),
            ),
        ],
    )]
    public function daftarDesa(Request $request): JsonResponse
    {
        $desa = Desa::query()
            ->select(['id', 'id_kecamatan', 'nama_desa'])
            ->with('kecamatan:id,nama_kecamatan,luas_wilayah_km2')
            ->orderBy('nama_desa')
            ->paginate(min($request->integer('per_page', 25), 100));

        return response()->json([
            'success' => true,
            'data' => $desa,
        ]);
    }

    #[OA\Get(
        path: '/api/v1/wilayah/resolve',
        summary: 'Resolusi koordinat ke wilayah desa (publik)',
        description: 'Mencari desa yang poligonnya melingkupi titik. Bila titik berada di celah antar poligon (sungai, jalan, pesisir), dipetakan ke desa terdekat dalam radius 300 meter dan `perkiraan` bernilai true.',
        tags: ['Master Data Wilayah'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/lat'),
            new OA\Parameter(ref: '#/components/parameters/lng'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Wilayah desa berhasil ditentukan',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', ref: '#/components/schemas/WilayahResolution'),
                    ],
                ),
            ),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationError'),
        ],
    )]
    public function deteksiWilayah(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $wilayah = $this->wilayahResolver->resolve(
            (float) $validated['lat'],
            (float) $validated['lng'],
        );

        if (! $wilayah) {
            return response()->json([
                'message' => sprintf(
                    'Titik lokasi berada di luar wilayah Kabupaten Jember, dan tidak ada desa dalam radius %d meter.',
                    (int) round($this->wilayahResolver->radiusPerkiraanMeter()),
                ),
            ], 404);
        }

        return response()->json(['data' => $wilayah]);
    }
}
