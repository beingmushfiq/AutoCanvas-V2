<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds baseline security response headers to every API response.
 *
 * The API serves JSON, so the default policy is maximally restrictive: no document
 * resources are ever needed. Each header is set only when the response does not
 * already carry it, so routes that render HTML (published websites and page
 * previews) keep the scoped Content-Security-Policy they set for themselves instead
 * of being clamped to the JSON default.
 *
 * HSTS is sent only over HTTPS: advertising it over plaintext dev traffic is both
 * meaningless and a footgun, and the header is ignored by browsers on http anyway.
 */
final class SecurityHeaders
{
    /**
     * @var array<string, string>
     */
    private const HEADERS = [
        'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; base-uri 'none'",
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Cross-Origin-Opener-Policy' => 'same-origin',
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];

    private const HSTS = 'max-age=31536000; includeSubDomains';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        if ($request->isSecure() && ! $response->headers->has('Strict-Transport-Security')) {
            $response->headers->set('Strict-Transport-Security', self::HSTS);
        }

        return $response;
    }
}
