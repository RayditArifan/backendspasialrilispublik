<?php

namespace Modules\Auth\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Auth\Models\User;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->id_role !== User::ROLE_SUPER_ADMIN) {
            abort(403, 'Akses hanya untuk super admin.');
        }

        return $next($request);
    }
}
