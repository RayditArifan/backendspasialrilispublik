<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyFrontendProxyKey
{
    public const HEADER_NAME = 'X-Frontend-Key';

    /**
     * Memastikan request API berasal dari server proxy frontend (BFF) ketika FRONTEND_PROXY_SECRET diisi.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expectedSecret = (string) config('app.frontend_proxy_secret', '');

        if ($expectedSecret === '' || $request->isMethod('OPTIONS')) {
            return $next($request);
        }

        $skipPatterns = (array) config('app.frontend_proxy_skip_routes', []);
        if ($skipPatterns !== [] && $request->is(...$skipPatterns)) {
            return $next($request);
        }

        $providedSecret = (string) $request->header(self::HEADER_NAME, '');

        if ($providedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses API hanya diizinkan melalui server frontend resmi.',
            ], 403);
        }

        return $next($request);
    }
}
