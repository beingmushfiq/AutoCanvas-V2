<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Modules\Identity\Application\WebAppUrl;
use App\Modules\Identity\Domain\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Fortify provides sign-in, password reset/change and two-factor under /api/v1/auth as a
 * headless JSON API. Registration and email verification are custom (no account enumeration).
 */
final class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Same answer whether or not the account exists (and when the broker throttles,
        // which also only happens for existing accounts).
        $generic = fn () => new class implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
        {
            public function toResponse($request): JsonResponse
            {
                return new JsonResponse([
                    'status' => 'reset_link_sent',
                    'message' => 'If an account exists for that email, a password reset link is on its way.',
                ]);
            }
        };
        $this->app->singleton(FailedPasswordResetLinkRequestResponse::class, $generic);
        $this->app->singleton(SuccessfulPasswordResetLinkRequestResponse::class, $generic);
    }

    public function boot(): void
    {
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        ResetPassword::createUrlUsing(fn (User $user, string $token): string => WebAppUrl::to('reset-password', [
            'token' => $token,
            'email' => $user->email,
        ]));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($request)));
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by((string) $request->session()->get('login.id')));
    }
}
