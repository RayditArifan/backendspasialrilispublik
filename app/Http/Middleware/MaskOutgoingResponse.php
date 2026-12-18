<?php

namespace App\Http\Middleware;

use App\Services\IdMaskingService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MaskOutgoingResponse
{
    /**
     * Header penanda internal bahwa payload response sudah dimask (misal dari cache pre-masked).
     */
    public const ALREADY_MASKED_HEADER = 'X-Id-Masking-Applied';

    /**
     * Lookup map atribut ID entitas yang wajib dimask secara O(1).
     *
     * @var array<string, true>
     */
    protected const TARGET_KEY_MAP = [
        'id'                    => true,
        'id_user'               => true,
        'id_petugas'            => true,
        'id_laporan'            => true,
        'id_laporan_droping'    => true,
        'id_laporan_geolistrik' => true,
        'id_survei_geolistrik'  => true,
        'id_pelapor'            => true,
        'id_validator'          => true,
        'id_admin'              => true,
        'target_id_user'        => true,
    ];

    /**
     * Branch array yang tidak mungkin berisi entity ID bisnis sehingga dilewati dari rekursi.
     *
     * @var array<string, true>
     */
    protected const SKIP_BRANCH_KEYS = [
        'geometry'      => true,
        'coordinates'   => true,
        'lokasi_parsed' => true,
        'lokasi'        => true,
        'foto'          => true,
        'fotos'         => true,
        'lampiran'      => true,
        'links'         => true,
        'meta'          => true,
    ];

    /**
     * Rute statis / poligon berat / non-entity ID yang bebas overhead dekode-enkode ulang.
     *
     * @var array<int, string>
     */
    protected const SKIP_ROUTE_PATTERNS = [
        'api/v1/peta/poligon-*',
        'api/v1/peta/batas-*',
        'api/v1/peta/sebaran-embung',
        'api/v1/desa',
        'api/v1/wilayah/resolve',
        'api/v1/katalog',
        'api/v1/katalog/*',
        'api/v1/geocode/*',
        'api/v1/tujuan-droping-air',
        'api/v1/status-pengaduan',
    ];

    /**
     * Handle an outgoing response: Enkripsi ID entitas pada response JSON secara efisien.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse || $response->getStatusCode() === 204) {
            return $response;
        }

        // Bypass jika controller sudah memask payload (mis. feed peta dari Cache::remember)
        if ($response->headers->has(self::ALREADY_MASKED_HEADER)) {
            $response->headers->remove(self::ALREADY_MASKED_HEADER);

            return $response;
        }

        if ($this->shouldSkipRoute($request)) {
            return $response;
        }

        $data = $response->getData(true);
        if (is_array($data)) {
            $changed = false;
            $maskedData = $this->maskRecursive($data, $changed);
            if ($changed) {
                $response->setData($maskedData);
            }
        }

        return $response;
    }

    /**
     * Cek apakah endpoint tidak mengandung entity ID sehingga aman melewati masking.
     */
    protected function shouldSkipRoute(Request $request): bool
    {
        $patterns = array_merge(
            self::SKIP_ROUTE_PATTERNS,
            (array) config('app.id_masking_skip_routes', [])
        );

        return $request->is(...$patterns);
    }

    /**
     * Rekursif menyusuri struktur array/objek response JSON sambil melompati cabang koordinat/file.
     */
    protected function maskRecursive(array $data, bool &$changed): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && isset(self::SKIP_BRANCH_KEYS[$key])) {
                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->maskRecursive($value, $changed);
            } elseif (is_string($value) && is_string($key) && isset(self::TARGET_KEY_MAP[$key])) {
                $masked = IdMaskingService::mask($value);
                if ($masked !== $value) {
                    $data[$key] = $masked;
                    $changed = true;
                }
            }
        }

        return $data;
    }
}
