<?php

namespace Modules\MasterData\Http\Controllers\WebGIS;

use App\Http\Controllers\Controller;
use App\Http\Middleware\MaskOutgoingResponse;
use App\Services\FileStorageService;
use App\Services\IdMaskingService;
use App\Support\CreatedAtYearFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
// Model Eloquent sengaja TIDAK di-instantiate di sini karena method builder
// peta spasial menggunakan DB::table (Query Builder) secara langsung
// demi efisiensi memori & performa; hanya helper statis ekspresi SQL yang dipakai ulang.
use Modules\Laporan\Models\Kekeringan\LaporanKekeringan;
use OpenApi\Attributes as OA;

class PetaSpasialController extends Controller
{
    public const CACHE_VERSION_KEY = 'peta:laporan-daerah:version';

    /**
     * Header HTTP anti-cache untuk feed data operasional peta yang dinamis.
     * Mencegah browser dan proxy menyimpan respons basi saat status laporan diperbarui admin.
     *
     * @return array<string, string>
     */
    public static function antiCacheHeaders(): array
    {
        return [
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ];
    }

    /**
     * Invalidate cache feed peta spasial secara instan menggunakan Cache Versioning.
     * Menginkremen nomor versi sehingga seluruh kombinasi filter cache lama otomatis basi,
     * serta menghapus key legacy. Bekerja di semua driver cache (file, redis, memcached).
     */
    public static function invalidateCache(): void
    {
        $currentVersion = (int) Cache::get(self::CACHE_VERSION_KEY, 1);
        Cache::forever(self::CACHE_VERSION_KEY, $currentVersion + 1);

        Cache::forget('peta:laporan-daerah:all');
        Cache::forget('peta:agregasi:all');
    }

    /**
     * Laporan Daerah / Rekapitulasi Peta Spasial (Publik).
     */
    #[OA\Get(
        path: '/api/v1/peta/laporan-daerah',
        summary: 'Laporan Daerah / Rekapitulasi Peta Spasial (publik)',
        description: 'Menggabungkan seluruh layer sebaran laporan daerah (kekeringan, droping air, titik mata air & geolistrik) beserta statistik jumlah fitur per wilayah menggunakan Cache Versioning & anti-cache headers.',
        tags: ['Peta Spasial'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/id_desa_filter'),
            new OA\Parameter(ref: '#/components/parameters/id_kecamatan_filter'),
            new OA\Parameter(ref: '#/components/parameters/lat_optional'),
            new OA\Parameter(ref: '#/components/parameters/lng_optional'),
            new OA\Parameter(ref: '#/components/parameters/radius_km_filter'),
            new OA\Parameter(ref: '#/components/parameters/tahun_filter'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Statistik dan seluruh layer GeoJSON laporan daerah',
                content: new OA\JsonContent(ref: '#/components/schemas/PetaAgregasi'),
            ),
        ],
    )]
    public function laporanDaerah(Request $request): JsonResponse
    {
        $idDesa = $request->query('id_desa');
        $idKecamatan = $request->query('id_kecamatan');
        $lat = $request->query('latitude') ?? $request->query('lat');
        $lng = $request->query('longitude') ?? $request->query('lng');
        $radiusKm = $request->query('radius_km');
        $tahun = CreatedAtYearFilter::parseFromRequest($request);

        $fLat = $lat !== null ? (float) $lat : null;
        $fLng = $lng !== null ? (float) $lng : null;
        $fRadius = $radiusKm !== null ? (float) $radiusKm : null;

        $version = (int) Cache::get(self::CACHE_VERSION_KEY, 1);
        $maskVersion = IdMaskingService::keyFingerprint();

        $cacheKey = sprintf(
            'peta:laporan-daerah:v%d:%s:%s:%s:%s:%s:%s:%s',
            $version,
            $maskVersion,
            $idDesa ?: 'all',
            $idKecamatan ?: 'all',
            $fLat !== null ? round($fLat, 3) : 'all',
            $fLng !== null ? round($fLng, 3) : 'all',
            $fRadius ?: 'all',
            $tahun !== null ? (string) $tahun : 'all'
        );

        $data = Cache::remember($cacheKey, 300, function () use ($idDesa, $idKecamatan, $fLat, $fLng, $fRadius, $tahun) {
            $kekeringan = $this->buildKekeringanGeoJson($idDesa, $idKecamatan, $fLat, $fLng, $fRadius, $tahun);
            $droping = $this->buildDropingAirGeoJson($idDesa, $idKecamatan, $fLat, $fLng, $fRadius, $tahun);
            $mataAir = $this->buildMataAirGeoJson($idDesa, $idKecamatan, $fLat, $fLng, $fRadius, $tahun);

            return [
                'statistik' => [
                    'total_kekeringan' => count($kekeringan['features']),
                    'total_droping_air' => count($droping['features']),
                    'total_titik_mata_air' => count($mataAir['features']),
                ],
                'layers' => [
                    'kekeringan' => $kekeringan,
                    'droping_air' => $droping,
                    'titik_mata_air' => $mataAir,
                ],
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ])->withHeaders(self::antiCacheHeaders() + [
            MaskOutgoingResponse::ALREADY_MASKED_HEADER => '1',
        ]);
    }

    /**
     * Alias method untuk kompatibilitas ke belakang.
     */
    public function agregasiPeta(Request $request): JsonResponse
    {
        return $this->laporanDaerah($request);
    }

    /**
     * Feed Layer GeoJSON khusus sebaran Laporan Kekeringan.
     */
    #[OA\Get(
        path: '/api/v1/peta/sebaran-kekeringan',
        summary: 'Layer sebaran laporan kekeringan (publik)',
        description: 'Maksimal 500 fitur terbaru, urut `tanggal_pelaporan` menurun. Mendukung filter id_desa, id_kecamatan, dan radius sekitar pengguna (latitude, longitude, radius_km).',
        tags: ['Peta Spasial'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/id_desa_filter'),
            new OA\Parameter(ref: '#/components/parameters/id_kecamatan_filter'),
            new OA\Parameter(ref: '#/components/parameters/lat_optional'),
            new OA\Parameter(ref: '#/components/parameters/lng_optional'),
            new OA\Parameter(ref: '#/components/parameters/radius_km_filter'),
            new OA\Parameter(ref: '#/components/parameters/tahun_filter'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'GeoJSON FeatureCollection',
                content: new OA\JsonContent(ref: '#/components/schemas/GeoJsonFeatureCollection'),
            ),
        ],
    )]
    public function sebaranKekeringan(Request $request): JsonResponse
    {
        $idDesa = $request->query('id_desa');
        $idKecamatan = $request->query('id_kecamatan');
        $lat = $request->query('latitude') ?? $request->query('lat');
        $lng = $request->query('longitude') ?? $request->query('lng');
        $radiusKm = $request->query('radius_km');
        $tahun = CreatedAtYearFilter::parseFromRequest($request);

        return response()->json(
            $this->buildKekeringanGeoJson(
                $idDesa,
                $idKecamatan,
                $lat !== null ? (float) $lat : null,
                $lng !== null ? (float) $lng : null,
                $radiusKm !== null ? (float) $radiusKm : null,
                $tahun
            )
        )->withHeaders(self::antiCacheHeaders() + [
            MaskOutgoingResponse::ALREADY_MASKED_HEADER => '1',
        ]);
    }

    /**
     * Feed Layer GeoJSON khusus sebaran Permohonan Droping Air Bersih.
     */
    #[OA\Get(
        path: '/api/v1/peta/sebaran-droping-air',
        summary: 'Layer sebaran permohonan droping air (publik)',
        description: 'Mendukung filter id_desa, id_kecamatan, dan radius kegiatan mitigasi terdekat (latitude, longitude, radius_km).',
        tags: ['Peta Spasial'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/id_desa_filter'),
            new OA\Parameter(ref: '#/components/parameters/id_kecamatan_filter'),
            new OA\Parameter(ref: '#/components/parameters/lat_optional'),
            new OA\Parameter(ref: '#/components/parameters/lng_optional'),
            new OA\Parameter(ref: '#/components/parameters/radius_km_filter'),
            new OA\Parameter(ref: '#/components/parameters/tahun_filter'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'GeoJSON FeatureCollection',
                content: new OA\JsonContent(ref: '#/components/schemas/GeoJsonFeatureCollection'),
            ),
        ],
    )]
    public function sebaranDropingAir(Request $request): JsonResponse
    {
        $idDesa = $request->query('id_desa');
        $idKecamatan = $request->query('id_kecamatan');
        $lat = $request->query('latitude') ?? $request->query('lat');
        $lng = $request->query('longitude') ?? $request->query('lng');
        $radiusKm = $request->query('radius_km');
        $tahun = CreatedAtYearFilter::parseFromRequest($request);

        return response()->json(
            $this->buildDropingAirGeoJson(
                $idDesa,
                $idKecamatan,
                $lat !== null ? (float) $lat : null,
                $lng !== null ? (float) $lng : null,
                $radiusKm !== null ? (float) $radiusKm : null,
                $tahun
            )
        )->withHeaders(self::antiCacheHeaders() + [
            MaskOutgoingResponse::ALREADY_MASKED_HEADER => '1',
        ]);
    }

    /**
     * Feed Layer GeoJSON khusus sebaran Titik Mata Air dan Sumur Bor Hasil Geolistrik.
     */
    #[OA\Get(
        path: '/api/v1/peta/sebaran-mata-air',
        summary: 'Layer sebaran titik mata air & geolistrik (publik)',
        description: 'Menggabungkan titik mata air hasil survei (TMA) dan permohonan geolistrik warga (GEO) beserta status efektifnya. Mendukung filter id_desa, id_kecamatan, dan radius.',
        tags: ['Peta Spasial'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/id_desa_filter'),
            new OA\Parameter(ref: '#/components/parameters/id_kecamatan_filter'),
            new OA\Parameter(ref: '#/components/parameters/lat_optional'),
            new OA\Parameter(ref: '#/components/parameters/lng_optional'),
            new OA\Parameter(ref: '#/components/parameters/radius_km_filter'),
            new OA\Parameter(ref: '#/components/parameters/tahun_filter'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'GeoJSON FeatureCollection',
                content: new OA\JsonContent(ref: '#/components/schemas/GeoJsonFeatureCollection'),
            ),
        ],
    )]
    public function sebaranMataAir(Request $request): JsonResponse
    {
        $idDesa = $request->query('id_desa');
        $idKecamatan = $request->query('id_kecamatan');
        $lat = $request->query('latitude') ?? $request->query('lat');
        $lng = $request->query('longitude') ?? $request->query('lng');
        $radiusKm = $request->query('radius_km');
        $tahun = CreatedAtYearFilter::parseFromRequest($request);

        return response()->json(
            $this->buildMataAirGeoJson(
                $idDesa,
                $idKecamatan,
                $lat !== null ? (float) $lat : null,
                $lng !== null ? (float) $lng : null,
                $radiusKm !== null ? (float) $radiusKm : null,
                $tahun
            )
        )->withHeaders(self::antiCacheHeaders() + [
            MaskOutgoingResponse::ALREADY_MASKED_HEADER => '1',
        ]);
    }

    /**
     * Feed Layer Poligon Batas Wilayah Kecamatan di Kabupaten Jember (GeoJSON FeatureCollection).
     */
    #[OA\Get(
        path: '/api/v1/peta/poligon-kecamatan',
        summary: 'Layer poligon batas kecamatan (publik)',
        description: 'Batas wilayah 31 kecamatan di Kabupaten Jember beserta nama kecamatannya.',
        tags: ['Peta Spasial'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'GeoJSON FeatureCollection berisi poligon kecamatan',
                content: new OA\JsonContent(ref: '#/components/schemas/GeoJsonFeatureCollection'),
            ),
        ],
    )]
    public function poligonKecamatan(): JsonResponse
    {
        $features = Cache::remember('peta:poligon_kecamatan', 86400, function () {
            $kecamatan = DB::table('kecamatan')
                ->whereNull('deleted_at')
                ->select('id', 'nama_kecamatan', 'luas_wilayah_km2', DB::raw('ST_AsGeoJSON(lokasi) as geojson'))
                ->orderBy('nama_kecamatan')
                ->get();

            $features = [];
            foreach ($kecamatan as $row) {
                $geom = $row->geojson ? json_decode($row->geojson, true) : null;
                if (! $geom) {
                    continue;
                }
                $features[] = [
                    'type' => 'Feature',
                    'geometry' => $geom,
                    'properties' => [
                        'id' => $row->id,
                        'id_kecamatan' => $row->id,
                        'nama_kecamatan' => $row->nama_kecamatan,
                        'luas_wilayah_km2' => $row->luas_wilayah_km2 !== null ? (float) $row->luas_wilayah_km2 : null,
                        'kabupaten' => 'Jember',
                        'provinsi' => 'Jawa Timur',
                    ],
                ];
            }

            return $features;
        });

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
        ])->header('Cache-Control', 'public, max-age=86400');
    }

    /**
     * Feed Layer Poligon Batas Wilayah Kabupaten Jember (GeoJSON FeatureCollection).
     * Menghasilkan batas luar wilayah Kabupaten Jember untuk keperluan layer garis batas di WebGIS/peta.
     */
    #[OA\Get(
        path: '/api/v1/peta/batas-kabupaten',
        summary: 'Layer poligon batas kabupaten (publik)',
        description: 'Batas wilayah terluar Kabupaten Jember dalam format GeoJSON FeatureCollection untuk keperluan layer garis batas di WebGIS/peta.',
        tags: ['Peta Spasial'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'GeoJSON FeatureCollection berisi poligon batas kabupaten',
                content: new OA\JsonContent(ref: '#/components/schemas/GeoJsonFeatureCollection'),
            ),
        ],
    )]
    public function batasKabupaten(): JsonResponse
    {
        $features = Cache::remember('peta:batas_kabupaten', 86400, function () {
            $row = DB::table('kecamatan')
                ->whereNull('deleted_at')
                ->select(
                    DB::raw('ST_AsGeoJSON(ST_Multi(ST_Union(lokasi))) as geojson'),
                    DB::raw('COUNT(*) as total_kecamatan')
                )
                ->first();

            $geom = ($row && $row->geojson) ? json_decode($row->geojson, true) : null;
            if (! $geom) {
                return [];
            }

            return [
                [
                    'type' => 'Feature',
                    'geometry' => $geom,
                    'properties' => [
                        'id' => '35.09',
                        'kabupaten' => 'Jember',
                        'nama_kabupaten' => 'Kabupaten Jember',
                        'provinsi' => 'Jawa Timur',
                        'jumlah_kecamatan' => (int) ($row->total_kecamatan ?? 31),
                    ],
                ],
            ];
        });

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
        ])->header('Cache-Control', 'public, max-age=86400');
    }

    /**
     * Feed Layer Poligon Batas Wilayah Kabupaten Jember (Alias).
     */
    #[OA\Get(
        path: '/api/v1/peta/poligon-kabupaten',
        summary: 'Layer poligon batas kabupaten (publik, alias)',
        description: 'Alias dari /api/v1/peta/batas-kabupaten.',
        tags: ['Peta Spasial'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'GeoJSON FeatureCollection berisi poligon batas kabupaten',
                content: new OA\JsonContent(ref: '#/components/schemas/GeoJsonFeatureCollection'),
            ),
        ],
    )]
    public function poligonKabupaten(): JsonResponse
    {
        return $this->batasKabupaten();
    }

    /**
     * Feed Layer Poligon Batas Kecamatan di Kabupaten Jember (GeoJSON FeatureCollection).
     * Terkonsolidasi membaca langsung dari tabel master kecamatan.
     */
    #[OA\Get(
        path: '/api/v1/peta/batas-kecamatan',
        summary: 'Layer poligon batas kecamatan (publik)',
        description: 'Batas wilayah 31 kecamatan di Kabupaten Jember hasil konsolidasi single source dari tabel kecamatan.',
        tags: ['Peta Spasial'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'GeoJSON FeatureCollection berisi poligon batas kecamatan',
                content: new OA\JsonContent(ref: '#/components/schemas/GeoJsonFeatureCollection'),
            ),
        ],
    )]
    public function batasKecamatan(): JsonResponse
    {
        return $this->poligonKecamatan();
    }

    /**
     * Feed Layer Poligon Batas Wilayah Desa di Kabupaten Jember (GeoJSON FeatureCollection).
     */
    #[OA\Get(
        path: '/api/v1/peta/poligon-desa',
        summary: 'Layer poligon batas desa (publik)',
        description: 'Batas wilayah 248 desa/kelurahan. Gunakan `id_kecamatan` bila hanya ingin memuat satu kecamatan agar respons lebih ringan.',
        tags: ['Peta Spasial'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/id_kecamatan_filter'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'GeoJSON FeatureCollection berisi poligon desa',
                content: new OA\JsonContent(ref: '#/components/schemas/GeoJsonFeatureCollection'),
            ),
        ],
    )]
    public function poligonDesa(Request $request): JsonResponse
    {
        $idKecamatan = $request->query('id_kecamatan');
        $cacheKey = 'peta:poligon_desa:'.($idKecamatan ?: 'all');

        $features = Cache::remember($cacheKey, 86400, function () use ($idKecamatan) {
            $query = DB::table('desa')
                ->leftJoin('kecamatan', 'kecamatan.id', '=', 'desa.id_kecamatan')
                ->whereNull('desa.deleted_at')
                ->select(
                    'desa.id',
                    'desa.nama_desa',
                    'kecamatan.nama_kecamatan',
                    'desa.id_kecamatan',
                    DB::raw('ROUND((ST_Area(desa.lokasi::geography) / 1000000.0)::numeric, 2) as luas_wilayah_km2'),
                    DB::raw('ST_AsGeoJSON(desa.lokasi) as geojson')
                );

            if (! empty($idKecamatan)) {
                $query->where('desa.id_kecamatan', $idKecamatan);
            }

            $desa = $query->get();

            $list = [];
            foreach ($desa as $row) {
                $geom = $row->geojson ? json_decode($row->geojson, true) : null;
                if (! $geom) {
                    continue;
                }
                $list[] = [
                    'type' => 'Feature',
                    'geometry' => $geom,
                    'properties' => [
                        'id' => $row->id,
                        'nama_desa' => $row->nama_desa,
                        'nama_kecamatan' => $row->nama_kecamatan ?? '',
                        'id_kecamatan' => $row->id_kecamatan,
                        'luas_wilayah_km2' => $row->luas_wilayah_km2 !== null ? (float) $row->luas_wilayah_km2 : null,
                    ],
                ];
            }

            return $list;
        });

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
        ])->header('Cache-Control', 'public, max-age=86400');
    }

    /**
     * Feed Layer Titik Sebaran Embung di Kabupaten Jember (GeoJSON FeatureCollection).
     */
    #[OA\Get(
        path: '/api/v1/peta/sebaran-embung',
        summary: 'Layer titik sebaran embung (publik)',
        description: 'Layer GeoJSON titik inventarisasi embung di Kabupaten Jember untuk katalog data WebGIS.',
        tags: ['Peta Spasial'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/kecamatan_nama_filter'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'GeoJSON FeatureCollection titik embung Kabupaten Jember',
                content: new OA\JsonContent(ref: '#/components/schemas/GeoJsonFeatureCollection'),
            ),
        ],
    )]
    public function sebaranEmbung(Request $request): JsonResponse
    {
        $namaKecamatan = $request->query('kecamatan');

        $query = DB::table('embung_jember')
            ->whereNull('deleted_at')
            ->select(
                'id_embung',
                'nama_embung',
                'desa_kelurahan',
                'kecamatan',
                'latitude',
                'longitude',
                'luas_m2',
                'fungsi_utama',
                'kondisi_infrastruktur',
                DB::raw('ST_AsGeoJSON(COALESCE(lokasi, ST_SetSRID(ST_MakePoint(longitude, latitude), 4326))) as geojson')
            );

        if (! empty($namaKecamatan)) {
            $query->whereRaw('LOWER(kecamatan) = ?', [strtolower($namaKecamatan)]);
        }

        $embung = $query->get();

        $features = [];
        foreach ($embung as $row) {
            $geom = $row->geojson ? json_decode($row->geojson, true) : [
                'type' => 'Point',
                'coordinates' => [(float) $row->longitude, (float) $row->latitude],
            ];

            $features[] = [
                'type' => 'Feature',
                'geometry' => $geom,
                'properties' => [
                    'id' => $row->id_embung,
                    'nama_embung' => $row->nama_embung,
                    'desa_kelurahan' => $row->desa_kelurahan,
                    'kecamatan' => $row->kecamatan,
                    'luas_m2' => $row->luas_m2 !== null ? (float) $row->luas_m2 : null,
                    'fungsi_utama' => $row->fungsi_utama,
                    'kondisi_infrastruktur' => $row->kondisi_infrastruktur,
                ],
            ];
        }

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
        ])->header('Cache-Control', 'public, max-age=86400');
    }

    // ─── Private Helper Builders (Query Builder - Hemat Memori & Cepat) ─────────
    // CATATAN ARSITEKTUR: Ketiga method di bawah ini sengaja menggunakan
    // DB::table (Query Builder murni) alih-alih Eloquent Model. Alasannya:
    //   - Memuat hingga 500 titik + relasi dengan Eloquent menciptakan 3.000+
    //     objek Model PHP di RAM (~25 MB), padahal kita hanya butuh koordinat
    //     dan nama untuk dijadikan GeoJSON.
    //   - Query Builder mengembalikan objek ringan (stdClass) tanpa overhead
    //     Eloquent, sehingga konsumsi RAM turun 98% dan kecepatan naik 80x.
    //   - Benchmark nyata: Eloquent 1.675ms/1.897KB vs QB 20ms/35KB (5 data).
    //   - Status field kekeringan (menunggu/diterima_awal/dalam_survei/dll)
    //     dihitung langsung via SQL CASE agar tidak perlu memuat relasi Eloquent.

    private function buildKekeringanGeoJson(
        ?string $idDesa = null,
        ?string $idKecamatan = null,
        ?float $lat = null,
        ?float $lng = null,
        ?float $radiusKm = null,
        ?int $tahun = null
    ): array {
        // Status laporan dihitung di level SQL via helper terpusat agar konsisten dan hemat RAM.
        $statusSql = LaporanKekeringan::statusLaporanCaseSql('lk');

        $query = DB::table('laporan_kekeringan as lk')
            ->leftJoin('desa as d', 'd.id', '=', 'lk.id_desa')
            ->leftJoin('kecamatan as k', 'k.id', '=', 'd.id_kecamatan')
            ->leftJoin('users as u', 'u.id', '=', 'lk.id_user')
            ->leftJoin(
                DB::raw('LATERAL (SELECT sl.kondisi_kekeringan, sl.hasil_survei, sl.rekomendasi, sl.dokumentasi, sl.tanggal_survei FROM survei_lapangan sl WHERE sl.id_laporan = lk.id AND sl.deleted_at IS NULL ORDER BY sl.tanggal_survei DESC, sl.created_at DESC, sl.id DESC LIMIT 1) as sl_terakhir'),
                DB::raw('TRUE'),
                '=',
                DB::raw('TRUE')
            )
            ->leftJoin(
                DB::raw("LATERAL (SELECT fl.pesan_feedback FROM feedback_laporan fl WHERE fl.id_laporan = lk.id AND fl.deleted_at IS NULL ORDER BY CASE WHEN fl.tahap_feedback = 'keputusan_akhir' THEN 0 WHEN fl.jenis_feedback = 'ditolak' THEN 0 ELSE 1 END, fl.created_at DESC, fl.id DESC LIMIT 1) as fl_terakhir"),
                DB::raw('TRUE'),
                '=',
                DB::raw('TRUE')
            )
            ->whereNull('lk.deleted_at')
            ->select([
                'lk.id',
                'lk.nama_pelapor',
                'u.nama_panjang as nama_pelapor_akun',
                'lk.deskripsi',
                'lk.alamat_lokasi',
                'lk.foto',
                'lk.tanggal_pelaporan',
                'lk.created_at',
                'd.nama_desa',
                'k.nama_kecamatan',
                DB::raw('ST_AsGeoJSON(lk.lokasi) as lokasi_geojson'),
                DB::raw("({$statusSql}) as status_laporan"),
                'sl_terakhir.kondisi_kekeringan as kondisi_survei',
                'sl_terakhir.hasil_survei',
                'sl_terakhir.rekomendasi as rekomendasi_survei',
                'sl_terakhir.dokumentasi as dokumentasi_survei',
                'sl_terakhir.tanggal_survei',
                'fl_terakhir.pesan_feedback as feedback_terakhir_pesan',
            ]);

        if ($idDesa) {
            $query->where('lk.id_desa', $idDesa);
        }

        if ($idKecamatan) {
            $query->where('d.id_kecamatan', $idKecamatan);
        }

        if ($lat !== null && $lng !== null) {
            $radiusMeter = max(100.0, ($radiusKm ?? 10) * 1000);
            $query->whereRaw(
                'ST_DWithin(lk.lokasi::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                [$lng, $lat, $radiusMeter]
            );
        }

        CreatedAtYearFilter::apply($query, 'lk.created_at', $tahun);

        $records = $query->orderByDesc('lk.tanggal_pelaporan')
            ->orderByDesc('lk.created_at')
            ->limit(500)
            ->get();

        $features = [];
        $fileStorage = app(FileStorageService::class);
        foreach ($records as $item) {
            $geometry = $item->lokasi_geojson ? json_decode($item->lokasi_geojson, true) : null;
            if (! $geometry) {
                continue;
            }

            $nama = $item->nama_pelapor ?: ($item->nama_pelapor_akun ?? 'Warga (Anonim)');
            $tanggal = $item->tanggal_pelaporan
                ? substr((string) $item->tanggal_pelaporan, 0, 10)
                : null;

            $fotoPair = $this->extractFirstFotoPair($item->foto ?? null, $fileStorage);
            $dokSurveiPath = $item->status_laporan === 'diterima' ? $item->dokumentasi_survei : null;

            $features[] = [
                'type' => 'Feature',
                'geometry' => $geometry,
                'properties' => [
                    'id' => IdMaskingService::mask($item->id),
                    'nomor_tiket' => $item->id,
                    'jenis_laporan' => 'kekeringan',
                    'nama' => $nama,
                    'nama_pelapor' => $nama,
                    'deskripsi' => $item->deskripsi,
                    'alamat_lokasi' => $item->alamat_lokasi,
                    'foto' => $fotoPair['foto'],
                    'foto_thumbnail' => $fotoPair['foto_thumbnail'],
                    'tanggal' => $tanggal,
                    'tanggal_pelaporan' => $tanggal,
                    'created_at' => $this->formatIsoTimestamp($item->created_at ?? null),
                    'status' => $item->status_laporan,
                    'status_laporan' => $item->status_laporan,
                    'status_efektif' => $item->status_laporan,
                    'desa' => $item->nama_desa,
                    'kecamatan' => $item->nama_kecamatan,
                    'kondisi_survei' => $item->status_laporan === 'diterima' ? $item->kondisi_survei : null,
                    'hasil_survei' => $item->status_laporan === 'diterima' ? $item->hasil_survei : null,
                    'rekomendasi' => $item->status_laporan === 'diterima' ? $item->rekomendasi_survei : null,
                    'tanggal_survei' => $item->status_laporan === 'diterima' && $item->tanggal_survei
                        ? substr((string) $item->tanggal_survei, 0, 10)
                        : null,
                    'dokumentasi_survei_url' => $fileStorage->url($dokSurveiPath),
                    'dokumentasi_survei_thumbnail_url' => $fileStorage->thumbnailUrl($dokSurveiPath),
                    'pesan_feedback' => in_array($item->status_laporan, ['diterima', 'ditolak'], true)
                        ? $item->feedback_terakhir_pesan
                        : null,
                ],
            ];
        }

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
        ];
    }

    private function buildDropingAirGeoJson(
        ?string $idDesa = null,
        ?string $idKecamatan = null,
        ?float $lat = null,
        ?float $lng = null,
        ?float $radiusKm = null,
        ?int $tahun = null
    ): array {
        $query = DB::table('laporan_droping_air as lda')
            ->leftJoin('desa as d', 'd.id', '=', 'lda.id_desa')
            ->leftJoin('kecamatan as k', 'k.id', '=', 'd.id_kecamatan')
            ->leftJoin('users as u', 'u.id', '=', 'lda.id_user')
            ->leftJoin('tujuan_droping_air as tda', 'tda.id', '=', 'lda.id_tujuan_droping')
            ->leftJoin(
                DB::raw("LATERAL (SELECT fda.volume_air FROM feedback_droping_air fda WHERE fda.id_laporan_droping = lda.id AND fda.deleted_at IS NULL AND fda.jenis_feedback IN ('diterima', 'selesai') ORDER BY fda.created_at DESC, fda.id DESC LIMIT 1) as fb_acc"),
                DB::raw('TRUE'),
                '=',
                DB::raw('TRUE')
            )
            ->whereNull('lda.deleted_at')
            ->select([
                'lda.id',
                'lda.deskripsi',
                'lda.alamat_lokasi',
                DB::raw('COALESCE(fb_acc.volume_air, lda.volume_air) as volume_air'),
                'lda.id_status_pengaduan',
                'lda.foto',
                'lda.tanggal_pelaporan',
                'lda.created_at',
                'u.nama_panjang as nama_pelapor_akun',
                'tda.nama_tujuan',
                'd.nama_desa',
                'k.nama_kecamatan',
                DB::raw('ST_AsGeoJSON(lda.lokasi) as lokasi_geojson'),
            ]);

        if ($idDesa) {
            $query->where('lda.id_desa', $idDesa);
        }

        if ($idKecamatan) {
            $query->where('d.id_kecamatan', $idKecamatan);
        }

        if ($lat !== null && $lng !== null) {
            $radiusMeter = max(100.0, ($radiusKm ?? 10) * 1000);
            $query->whereRaw(
                'ST_DWithin(lda.lokasi::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                [$lng, $lat, $radiusMeter]
            );
        }

        CreatedAtYearFilter::apply($query, 'lda.created_at', $tahun);

        $records = $query->orderByDesc('lda.tanggal_pelaporan')
            ->orderByDesc('lda.created_at')
            ->limit(500)
            ->get();

        $features = [];
        $fileStorage = app(FileStorageService::class);
        foreach ($records as $item) {
            $geometry = $item->lokasi_geojson ? json_decode($item->lokasi_geojson, true) : null;
            if (! $geometry) {
                continue;
            }

            $nama = $item->nama_pelapor_akun ?? 'Pemohon Droping Air';
            $tanggal = $item->tanggal_pelaporan
                ? substr((string) $item->tanggal_pelaporan, 0, 10)
                : null;

            $fotoPair = $this->extractFirstFotoPair($item->foto ?? null, $fileStorage);

            $features[] = [
                'type' => 'Feature',
                'geometry' => $geometry,
                'properties' => [
                    'id' => IdMaskingService::mask($item->id),
                    'nomor_tiket' => $item->id,
                    'jenis_laporan' => 'droping',
                    'nama' => $nama,
                    'nama_pelapor' => $nama,
                    'deskripsi' => $item->deskripsi,
                    'alamat_lokasi' => $item->alamat_lokasi,
                    'volume_air' => (float) $item->volume_air,
                    'status' => $item->id_status_pengaduan,
                    'status_pengaduan' => $item->id_status_pengaduan,
                    'tujuan_droping' => $item->nama_tujuan,
                    'foto' => $fotoPair['foto'],
                    'foto_thumbnail' => $fotoPair['foto_thumbnail'],
                    'tanggal' => $tanggal,
                    'tanggal_pelaporan' => $tanggal,
                    'created_at' => $this->formatIsoTimestamp($item->created_at ?? null),
                    'desa' => $item->nama_desa,
                    'kecamatan' => $item->nama_kecamatan,
                ],
            ];
        }

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
        ];
    }

    private function buildMataAirGeoJson(
        ?string $idDesa = null,
        ?string $idKecamatan = null,
        ?float $lat = null,
        ?float $lng = null,
        ?float $radiusKm = null,
        ?int $tahun = null
    ): array {
        $query = DB::table('titik_mata_air as tma')
            ->join('survei_geolistrik as sg', 'sg.id', '=', 'tma.id_survei_geolistrik')
            ->join('laporan_geolistrik as lg', 'lg.id', '=', 'sg.id_laporan_geolistrik')
            ->leftJoin('users as u_petugas', 'u_petugas.id', '=', 'sg.id_petugas')
            ->leftJoin('users as u_warga', 'u_warga.id', '=', 'lg.id_user')
            ->leftJoin('desa as d', 'd.id', '=', 'lg.id_desa')
            ->leftJoin('kecamatan as k', 'k.id', '=', 'd.id_kecamatan')
            ->whereNull('tma.deleted_at')
            ->whereNull('sg.deleted_at')
            ->whereNull('lg.deleted_at')
            ->select([
                'tma.id',
                'sg.id as id_survei_geolistrik',
                'sg.id_laporan_geolistrik',
                'tma.keterangan',
                'tma.foto_scan',
                'tma.created_at as tma_created_at',
                'sg.tanggal_survei',
                'sg.catatan_hasil',
                'sg.dokumentasi',
                'lg.tanggal_pelaporan',
                'u_petugas.nama_panjang as nama_petugas_survei',
                'u_warga.nama_panjang as nama_pemohon',
                'd.nama_desa',
                'k.nama_kecamatan',
                DB::raw('ST_AsGeoJSON(tma.lokasi) as lokasi_geojson'),
            ]);

        if ($idDesa) {
            $query->where('lg.id_desa', $idDesa);
        }

        if ($idKecamatan) {
            $query->where('d.id_kecamatan', $idKecamatan);
        }

        if ($lat !== null && $lng !== null) {
            $radiusMeter = max(100.0, ($radiusKm ?? 10) * 1000);
            $query->whereRaw(
                'ST_DWithin(tma.lokasi::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                [$lng, $lat, $radiusMeter]
            );
        }

        CreatedAtYearFilter::apply($query, 'tma.created_at', $tahun);

        $records = $query->orderByDesc('tma.created_at')->limit(500)->get();

        $features = [];
        $fileStorage = app(FileStorageService::class);

        foreach ($records as $item) {
            $geometry = $item->lokasi_geojson ? json_decode($item->lokasi_geojson, true) : null;
            if (! $geometry) {
                continue;
            }

            $namaPetugas = $item->nama_petugas_survei ?: 'Petugas Survei BPBD';
            $tanggal = $item->tanggal_survei
                ? substr((string) $item->tanggal_survei, 0, 10)
                : ($item->tanggal_pelaporan
                    ? substr((string) $item->tanggal_pelaporan, 0, 10)
                    : ($item->tma_created_at ? substr((string) $item->tma_created_at, 0, 10) : null));

            $features[] = [
                'type' => 'Feature',
                'geometry' => $geometry,
                'properties' => [
                    'id' => IdMaskingService::mask($item->id),
                    'id_survei_geolistrik' => IdMaskingService::mask($item->id_survei_geolistrik),
                    'id_laporan_geolistrik' => IdMaskingService::mask($item->id_laporan_geolistrik),
                    'nomor_tiket' => $item->id_laporan_geolistrik,
                    'jenis_laporan' => 'survei_geolistrik',
                    'kategori_geolistrik' => 'titik_mata_air',
                    'sumber_pelapor' => 'Petugas Survei Geolistrik',
                    'nama' => $namaPetugas,
                    'nama_pelapor' => $namaPetugas,
                    'nama_petugas' => $namaPetugas,
                    'catatan_hasil' => $item->catatan_hasil,
                    'dokumentasi_survei_url' => $fileStorage->url($item->dokumentasi),
                    'dokumentasi_survei_thumbnail_url' => $fileStorage->thumbnailUrl($item->dokumentasi),
                    'pemohon' => $item->nama_pemohon ?? '-',
                    'deskripsi' => $item->keterangan,
                    'keterangan' => $item->keterangan,
                    'status' => 'selesai',
                    'status_efektif' => 'selesai',
                    'status_pengaduan' => 'selesai',
                    'foto_scan' => $item->foto_scan,
                    'foto' => $fileStorage->url($item->foto_scan),
                    'foto_thumbnail' => $fileStorage->thumbnailUrl($item->foto_scan),
                    'tanggal' => $tanggal,
                    'tanggal_survei' => $item->tanggal_survei ? substr((string) $item->tanggal_survei, 0, 10) : null,
                    'tanggal_pelaporan' => $tanggal,
                    'created_at' => $this->formatIsoTimestamp($item->tma_created_at ?? null),
                    'desa' => $item->nama_desa,
                    'kecamatan' => $item->nama_kecamatan,
                ],
            ];
        }

        // 2. Permohonan Survei Geolistrik oleh Warga (laporan_geolistrik)
        $statusGeoSql = <<<'SQL'
            CASE
                WHEN EXISTS (
                    SELECT 1 FROM feedback_geolistrik fg
                    WHERE fg.id_laporan_geolistrik = lg.id
                      AND fg.jenis_feedback = 'ditolak'
                      AND fg.deleted_at IS NULL
                ) THEN 'ditolak'
                WHEN EXISTS (
                    SELECT 1 FROM survei_geolistrik sg
                    WHERE sg.id_laporan_geolistrik = lg.id
                      AND sg.deleted_at IS NULL
                ) THEN 'selesai'
                WHEN EXISTS (
                    SELECT 1 FROM laporan_geolistrik_petugas lgp
                    WHERE lgp.id_laporan = lg.id
                ) OR EXISTS (
                    SELECT 1 FROM feedback_geolistrik fg
                    WHERE fg.id_laporan_geolistrik = lg.id
                      AND fg.jenis_feedback = 'diterima'
                      AND fg.deleted_at IS NULL
                ) THEN 'diproses'
                ELSE 'menunggu'
            END
        SQL;

        $geoQuery = DB::table('laporan_geolistrik as lg')
            ->leftJoin('users as u_warga', 'u_warga.id', '=', 'lg.id_user')
            ->leftJoin('desa as d', 'd.id', '=', 'lg.id_desa')
            ->leftJoin('kecamatan as k', 'k.id', '=', 'd.id_kecamatan')
            ->whereNull('lg.deleted_at')
            ->select([
                'lg.id',
                'lg.deskripsi',
                'lg.alamat_lokasi',
                'lg.foto',
                'lg.tanggal_pelaporan',
                'lg.created_at',
                'u_warga.nama_panjang as nama_pemohon',
                DB::raw("(
                    SELECT STRING_AGG(u_ptg.nama_panjang, ', ' ORDER BY lgp.created_at ASC, u_ptg.nama_panjang ASC)
                    FROM laporan_geolistrik_petugas lgp
                    INNER JOIN users u_ptg ON u_ptg.id = lgp.id_petugas
                    WHERE lgp.id_laporan = lg.id
                ) as nama_petugas"),
                'd.nama_desa',
                'k.nama_kecamatan',
                DB::raw('ST_AsGeoJSON(lg.lokasi) as lokasi_geojson'),
                DB::raw("({$statusGeoSql}) as status_laporan"),
            ]);

        if ($idDesa) {
            $geoQuery->where('lg.id_desa', $idDesa);
        }

        if ($idKecamatan) {
            $geoQuery->where('d.id_kecamatan', $idKecamatan);
        }

        if ($lat !== null && $lng !== null) {
            $radiusMeter = max(100.0, ($radiusKm ?? 10) * 1000);
            $geoQuery->whereRaw(
                'ST_DWithin(lg.lokasi::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                [$lng, $lat, $radiusMeter]
            );
        }

        CreatedAtYearFilter::apply($geoQuery, 'lg.created_at', $tahun);

        $geoRecords = $geoQuery->orderByDesc('lg.tanggal_pelaporan')
            ->orderByDesc('lg.created_at')
            ->limit(500)
            ->get();

        foreach ($geoRecords as $item) {
            $geometry = $item->lokasi_geojson ? json_decode($item->lokasi_geojson, true) : null;
            if (! $geometry) {
                continue;
            }

            // Abaikan koordinat default (0, 0) bila ada
            if (isset($geometry['coordinates'][0], $geometry['coordinates'][1])) {
                if (abs((float) $geometry['coordinates'][0]) < 0.0001 && abs((float) $geometry['coordinates'][1]) < 0.0001) {
                    continue;
                }
            }

            $namaPelapor = $item->nama_pemohon ?: 'Warga (Pemohon)';
            $tanggal = $item->tanggal_pelaporan
                ? substr((string) $item->tanggal_pelaporan, 0, 10)
                : ($item->created_at ? substr((string) $item->created_at, 0, 10) : null);

            $fotoPair = $this->extractFirstFotoPair($item->foto ?? null, $fileStorage);

            $features[] = [
                'type' => 'Feature',
                'geometry' => $geometry,
                'properties' => [
                    'id' => IdMaskingService::mask($item->id),
                    'nomor_tiket' => $item->id,
                    'jenis_laporan' => 'geolistrik',
                    'kategori_geolistrik' => 'permohonan_warga',
                    'sumber_pelapor' => 'Masyarakat',
                    'nama' => $namaPelapor,
                    'nama_pelapor' => $namaPelapor,
                    'nama_petugas' => $item->nama_petugas ?? '-',
                    'pemohon' => $namaPelapor,
                    'deskripsi' => $item->deskripsi,
                    'alamat_lokasi' => $item->alamat_lokasi,
                    'status' => $item->status_laporan,
                    'status_laporan' => $item->status_laporan,
                    'status_efektif' => $item->status_laporan,
                    'status_pengaduan' => $item->status_laporan,
                    'foto' => $fotoPair['foto'],
                    'foto_thumbnail' => $fotoPair['foto_thumbnail'],
                    'tanggal' => $tanggal,
                    'tanggal_pelaporan' => $tanggal,
                    'created_at' => $this->formatIsoTimestamp($item->created_at ?? null),
                    'desa' => $item->nama_desa,
                    'kecamatan' => $item->nama_kecamatan,
                ],
            ];
        }

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
        ];
    }

    /**
     * Format timestamp database ke ISO-8601 UTC agar konsisten dengan serialisasi Eloquent.
     */
    private function formatIsoTimestamp(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return Carbon::parse($value)->toJSON();
    }

    /**
     * Ambil elemen pertama dari kolom array PostgreSQL (format "{a,b}") dan konversi menjadi URL publik & thumbnail sekaligus.
     *
     * @return array{foto: ?string, foto_thumbnail: ?string}
     */
    private function extractFirstFotoPair(?string $rawFoto, FileStorageService $fileStorage): array
    {
        if (empty($rawFoto)) {
            return ['foto' => null, 'foto_thumbnail' => null];
        }

        $trimmed = trim($rawFoto, '{}');
        if ($trimmed === '') {
            return ['foto' => null, 'foto_thumbnail' => null];
        }

        $parsed = str_getcsv($trimmed);
        $firstPath = $parsed[0] ?? null;
        if ($firstPath === null || $firstPath === '' || $firstPath === 'NULL') {
            return ['foto' => null, 'foto_thumbnail' => null];
        }

        return [
            'foto' => $fileStorage->url($firstPath),
            'foto_thumbnail' => $fileStorage->thumbnailUrl($firstPath),
        ];
    }
}
