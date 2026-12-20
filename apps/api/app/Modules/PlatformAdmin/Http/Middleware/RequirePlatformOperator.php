<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Http\Middleware;

use App\Modules\Identity\Domain\User;
use App\Shared\Http\Errors\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hard isolation boundary for /api/v1/admin/*:
 * - Non-operators receive 404 (stealth; never reveals the operator surface exists).
 * - Operators without confirmed TOTP two-factor authentication receive 403 mfa.required.
 */
final class RequirePlatformOperator
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->isPlatformOperator()) {
            throw new ApiException('not_found', 'Not found.', 404);
        }

        if (! $user->hasTwoFactorEnabled()) {
            throw new ApiException(
                'mfa.required',
                'Two-factor authentication is mandatory to access the Platform Operator Console.',
                403,
            );
        }

        return $next($request);
    }
}
