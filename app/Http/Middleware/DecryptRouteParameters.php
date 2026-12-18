<?php

namespace App\Http\Middleware;

use App\Services\IdMaskingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DecryptRouteParameters
{
    /**
     * Atribut internal request untuk menandai field yang benar-benar didekripsi dari token masking.
     */
    public const UNMASKED_FIELDS_ATTR = '_unmasked_fields';

    /**
     * Cek apakah salah satu field berasal dari token masking yang sudah didekripsi middleware ini.
     */
    public static function wasUnmasked(Request $request, string ...$fields): bool
    {
        $unmasked = (array) $request->attributes->get(self::UNMASKED_FIELDS_ATTR, []);
        foreach ($fields as $field) {
            if (! empty($unmasked[$field])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Nama field ID pada route, query string, atau body JSON/form yang perlu didekripsi.
     */
    protected const TARGET_ID_FIELDS = [
        'id',
        'nomor_referensi',
        'id_user',
        'id_petugas',
        'id_laporan',
        'id_laporan_droping',
        'id_laporan_geolistrik',
        'id_survei_geolistrik',
        'id_pelapor',
        'id_validator',
        'id_admin',
        'ditugaskan_oleh',
        'target_id_user',
    ];

    /**
     * Handle incoming request: dekripsi parameter ID pada route, query, dan body secara transparan.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $unmaskedFields = [];

        // 1. Dekripsi semua parameter string pada URL rute ({id}, {user}, {laporan}, dll.)
        $route = $request->route();
        if ($route) {
            foreach ($route->parameters() as $paramName => $rawVal) {
                if (is_string($rawVal)) {
                    $unmasked = IdMaskingService::unmask($rawVal);
                    if ($unmasked !== $rawVal) {
                        $route->setParameter($paramName, $unmasked);
                        $unmaskedFields[$paramName] = true;
                    }
                }
            }
        }

        // 2. Dekripsi ID pada query string (?id=..., ?nomor_referensi=..., ?id_admin=..., ?target_id_user=..., ?id_laporan=...)
        foreach (self::TARGET_ID_FIELDS as $field) {
            if ($request->query->has($field)) {
                $val = $request->query->get($field);
                if (is_string($val)) {
                    $unmasked = IdMaskingService::unmask($val);
                    if ($unmasked !== $val) {
                        $request->query->set($field, $unmasked);
                        $unmaskedFields[$field] = true;
                    }
                }
            }
        }

        // 3. Dekripsi ID relasi pada body (JSON / form input), termasuk fallback raw JSON tanpa header Content-Type
        if ($request->isJson() || (! $request->isMethod('GET') && ! $request->isMethod('HEAD'))) {
            $bodyAll = $request->isJson()
                ? $request->json()->all()
                : $request->request->all();
            $mutatedBody = [];

            foreach (self::TARGET_ID_FIELDS as $field) {
                if (isset($bodyAll[$field]) && is_string($bodyAll[$field])) {
                    $unmasked = IdMaskingService::unmask($bodyAll[$field]);
                    if ($unmasked !== $bodyAll[$field]) {
                        $mutatedBody[$field] = $unmasked;
                        $unmaskedFields[$field] = true;
                    }
                }
            }

            // Fallback bila payload JSON mentah dikirim tanpa header Content-Type: application/json
            if ($bodyAll === [] && ! $request->isJson()) {
                $content = $request->getContent();
                if (is_string($content) && $content !== '' && str_starts_with(ltrim($content), '{')) {
                    $decoded = json_decode($content, true);
                    if (is_array($decoded)) {
                        $changedRaw = false;
                        foreach (self::TARGET_ID_FIELDS as $field) {
                            if (isset($decoded[$field]) && is_string($decoded[$field])) {
                                $unmasked = IdMaskingService::unmask($decoded[$field]);
                                if ($unmasked !== $decoded[$field]) {
                                    $decoded[$field] = $unmasked;
                                    $unmaskedFields[$field] = true;
                                    $changedRaw = true;
                                }
                            }
                        }
                        if ($changedRaw) {
                            $mutatedBody = $decoded;
                        }
                    }
                }
            }

            if ($mutatedBody !== []) {
                $request->merge($mutatedBody);
            }
        }

        if ($unmaskedFields !== []) {
            $request->attributes->set(self::UNMASKED_FIELDS_ATTR, $unmaskedFields);
        }

        return $next($request);
    }
}
