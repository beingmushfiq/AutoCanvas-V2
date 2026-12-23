<?php

declare(strict_types=1);

use App\Modules\Demo\Http\Middleware\DemoGuard;
use App\Modules\Identity\Http\Middleware\EnsureEmailIsVerified;
use App\Modules\Identity\Http\Middleware\RequirePasswordConfirmation;
use App\Modules\PlatformAdmin\Http\Middleware\RequirePlatformOperator;
use App\Modules\Tenancy\Http\Middleware\RequireWorkspacePermission;
use App\Modules\Tenancy\Http\Middleware\ResolveWorkspace;
use App\Shared\Features\RequireFeature;
use App\Shared\Http\Errors\ApiErrorRenderer;
use App\Shared\Http\Middleware\AssignRequestId;
use App\Shared\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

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

        // First-party SPA requests (SANCTUM_STATEFUL_DOMAINS) get session cookies and CSRF checks.
        $middleware->statefulApi();
        // Website form posts, HMAC-verified automation webhooks, and signed local media uploads authenticate without CSRF cookies.
        $middleware->validateCsrfTokens(except: ['api/v1/website-forms/*', 'api/v1/automation/webhooks/*', 'api/v1/media/signed/*']);
        $middleware->throttleApi();

        // Baseline security headers on every API response (set-if-absent, so HTML
        // routes keep their own scoped CSP).
        $middleware->api(append: [SecurityHeaders::class, DemoGuard::class]);

        $middleware->alias([
            'workspace' => ResolveWorkspace::class,
            'permission' => RequireWorkspacePermission::class,
            'feature' => RequireFeature::class,
            'verified.email' => EnsureEmailIsVerified::class,
            'platform.operator' => RequirePlatformOperator::class,
            // Used by Fortify's two-factor routes; answers 423 in the standard error envelope.
            'password.confirm' => RequirePasswordConfirmation::class,
        ]);

        // Unauthenticated API calls get 401 JSON, never a redirect to a login page.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Report exceptions to Sentry (error reporting only). Dormant until a DSN is
        // configured, so local and test runs send nothing. Reporting is independent of
        // the JSON rendering below: capture happens first, then our own error envelope.
        Integration::handles($exceptions);

        $isApi = fn (Request $request): bool => $request->is('api/*');

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $isApi($request) || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) use ($isApi) {
            return $isApi($request) ? app(ApiErrorRenderer::class)->render($e, $request) : null;
        });
    })->create();
