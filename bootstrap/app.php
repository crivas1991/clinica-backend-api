<?php

use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only the private Docker networks (frontend container / Caddy) may set X-Forwarded-*.
        $middleware->trustProxies(
            at: array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '')))),
        );

        $middleware->append(SecurityHeaders::class);

        $middleware->alias([
            'password.changed' => EnsurePasswordIsChanged::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // This is a JSON-only API.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => true);

        // Never log secrets sent in a failing request.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation']);

        // Generic message: do not echo the requested path or model names back to the client.
        $exceptions->render(fn (NotFoundHttpException $e) => response()->json([
            'message' => __('Recurso no encontrado.'),
        ], 404));

        // Missing permission (spatie middleware or a Form Request's authorize()): generic message in Spanish.
        $exceptions->render(fn (UnauthorizedException|AccessDeniedHttpException $e) => response()->json([
            'message' => __('No tiene permiso para realizar esta acción.'),
        ], 403));
    })->create();
