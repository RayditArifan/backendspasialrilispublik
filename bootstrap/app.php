<?php

use App\Http\Middleware\DecryptRouteParameters;
use App\Http\Middleware\MaskOutgoingResponse;
use App\Http\Middleware\VerifyFrontendProxyKey;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Modules\Auth\Http\Middleware\EnsureAdminOrSuperAdmin;
use Modules\Auth\Http\Middleware\EnsureSuperAdmin;
use Modules\Auth\Http\Middleware\EnsureUserIsActive;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            VerifyFrontendProxyKey::class,
            DecryptRouteParameters::class,
        ]);
        $middleware->api(append: [
            MaskOutgoingResponse::class,
        ]);
        $middleware->prependToPriorityList(
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            DecryptRouteParameters::class,
        );
        $middleware->prependToPriorityList(
            DecryptRouteParameters::class,
            VerifyFrontendProxyKey::class,
        );
        $middleware->alias([
            'super-admin'  => EnsureSuperAdmin::class,
            'admin-access' => EnsureAdminOrSuperAdmin::class,
            'user-active'  => EnsureUserIsActive::class,
        ]);
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (\PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $message = match (true) {
                    $e instanceof \PHPOpenSourceSaver\JWTAuth\Exceptions\TokenBlacklistedException => 'Token telah diblacklist atau tidak berlaku.',
                    $e instanceof \PHPOpenSourceSaver\JWTAuth\Exceptions\TokenExpiredException     => 'Token telah kedaluwarsa.',
                    $e instanceof \PHPOpenSourceSaver\JWTAuth\Exceptions\TokenInvalidException     => 'Token tidak valid.',
                    default                                                                        => 'Gagal memproses token autentikasi.',
                };

                return response()->json([
                    'message' => $message,
                ], 401);
            }
        });
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $previous = $e->getPrevious();
                $message = ($previous instanceof \Illuminate\Database\Eloquent\ModelNotFoundException)
                    ? 'Data yang diminta tidak ditemukan.'
                    : ($e->getMessage() ?: 'Rute atau data tidak ditemukan.');

                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 404);
            }
        });
    })->create();
