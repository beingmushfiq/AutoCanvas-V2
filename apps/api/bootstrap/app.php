<?php

declare(strict_types=1);

use App\Shared\Http\Errors\ApiErrorRenderer;
use App\Shared\Http\Middleware\AssignRequestId;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // First, so even failures in later middleware carry a correlation ID.
        $middleware->prepend(AssignRequestId::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $request): bool => $request->is('api/*');

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $isApi($request) || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            return $isApi($request) ? app(ApiErrorRenderer::class)->render($e, $request) : null;
        });
    })->create();
