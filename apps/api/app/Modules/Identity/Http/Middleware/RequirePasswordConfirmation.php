<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Middleware;

use App\Shared\Http\Errors\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces Laravel's `password.confirm` middleware for the JSON API so its 423 uses the
 * standard error envelope. Fortify's two-factor routes rely on this alias.
 */
final class RequirePasswordConfirmation
{
    public function handle(Request $request, Closure $next): Response
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);
        $timeout = (int) config('auth.password_timeout', 10800);

        if (time() - $confirmedAt > $timeout) {
            throw new ApiException(
                'auth.password_confirmation_required',
                'Confirm your password to continue.',
                423,
            );
        }

        return $next($request);
    }
}
