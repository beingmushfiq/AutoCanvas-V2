<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Sentry\State\Scope;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request a correlation ID, shared with logs, queued jobs and error responses.
 *
 * A client-supplied X-Request-Id is reused only when it is a safe, bounded token, so it can
 * never inject content into logs or headers.
 */
final class AssignRequestId
{
    public const HEADER = 'X-Request-Id';

    public const ATTRIBUTE = 'request_id';

    private const SAFE_PATTERN = '/^[A-Za-z0-9._:-]{8,128}$/';

    public function handle(Request $request, Closure $next): Response
    {
        $requestId = self::resolve($request);

        $request->attributes->set(self::ATTRIBUTE, $requestId);
        // Context is added to every log record and propagated to jobs dispatched by this request.
        Context::add('request_id', $requestId);
        // Tag the Sentry scope so a captured error links back to its log line. A no-op when
        // Sentry has no DSN; nothing is transmitted.
        \Sentry\configureScope(static function (Scope $scope) use ($requestId): void {
            $scope->setTag('request_id', $requestId);
        });

        $response = $next($request);
        $response->headers->set(self::HEADER, $requestId);

        return $response;
    }

    /**
     * The request's correlation ID, assigning one if the middleware has not run yet
     * (for example when an exception is rendered before the middleware stack).
     */
    public static function for(Request $request): string
    {
        $existing = $request->attributes->get(self::ATTRIBUTE);
        if (is_string($existing)) {
            return $existing;
        }

        $requestId = self::resolve($request);
        $request->attributes->set(self::ATTRIBUTE, $requestId);

        return $requestId;
    }

    private static function resolve(Request $request): string
    {
        $incoming = $request->headers->get(self::HEADER);

        if (is_string($incoming) && preg_match(self::SAFE_PATTERN, $incoming) === 1) {
            return $incoming;
        }

        return 'req_'.Str::lower((string) Str::ulid());
    }
}
