<?php

namespace Modules\Auth\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Memastikan akun user yang terautentikasi dalam status aktif (is_active = true).
     *
     * Jika akun berstatus tidak aktif (is_active = false):
     * 1. Token JWT yang digunakan pada request langsung dimasukkan ke Blacklist.
     * 2. Melempar AuthenticationException agar format respon JSON seragam (HTTP 401).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth('api')->user() ?? $request->user();

        if ($user) {
            // Periksa status is_active secara real-time langsung dari database
            $isActive = (bool) DB::table('users')
                ->where('id', $user->id)
                ->value('is_active');

            if (! $isActive) {
                try {
                    // Invalidate token saat ini dan masukkan ke JWT Blacklist
                    auth('api')->invalidate(true);
                } catch (\Throwable) {
                    // Abaikan jika token sudah tidak valid / tidak ada
                }

                throw new AuthenticationException('Akun tidak aktif, hubungi admin.');
            }
        }

        return $next($request);
    }
}
