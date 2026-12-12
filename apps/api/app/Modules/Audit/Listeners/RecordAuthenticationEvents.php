<?php

declare(strict_types=1);

namespace App\Modules\Audit\Listeners;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/** Account-level security events (no workspace) for investigations and the user's security history. */
final class RecordAuthenticationEvents
{
    public function __construct(private readonly AuditLog $audit) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, fn (Login $e) => $this->forUser('auth.login', $e->user, ['remember' => $e->remember]));
        $events->listen(Logout::class, fn (Logout $e) => $this->forUser('auth.logout', $e->user));
        // Only failures against a real account are recorded, and never the attempted email.
        $events->listen(Failed::class, fn (Failed $e) => $this->forUser('auth.login_failed', $e->user));
        $events->listen(TwoFactorAuthenticationConfirmed::class, fn ($e) => $this->forUser('auth.two_factor_enabled', $e->user));
        $events->listen(TwoFactorAuthenticationDisabled::class, fn ($e) => $this->forUser('auth.two_factor_disabled', $e->user));
        $events->listen(TwoFactorAuthenticationFailed::class, fn ($e) => $this->forUser('auth.two_factor_failed', $e->user));
        $events->listen(RecoveryCodesGenerated::class, fn ($e) => $this->forUser('auth.recovery_codes_regenerated', $e->user));
        $events->listen(RecoveryCodeReplaced::class, fn ($e) => $this->forUser('auth.recovery_code_used', $e->user));
    }

    /** @param array<string, mixed> $metadata */
    private function forUser(string $action, mixed $user, array $metadata = []): void
    {
        if ($user instanceof User) {
            $this->audit->record($action, subject: $user, metadata: $metadata, actor: $user);
        }
    }
}
