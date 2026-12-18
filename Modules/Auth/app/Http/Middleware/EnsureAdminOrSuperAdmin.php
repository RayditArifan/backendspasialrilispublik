<?php

namespace Modules\Auth\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Auth\Models\User;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminOrSuperAdmin
{
    /**
     * Memastikan hanya Admin atau Super Admin yang dapat mengakses endpoint.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasAdminAccess()) {
            abort(403, 'Akses ditolak: Hanya Admin BPBD atau Super Admin yang dapat mengakses fitur ini.');
        }

        return $next($request);
    }
}
