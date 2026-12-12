<?php

declare(strict_types=1);

namespace App\Modules\Audit\Application;

use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Records security and administration events (docs/SECURITY.md, E02-07).
 *
 * Callers pass only safe metadata; keys that look secret are redacted regardless. IP addresses
 * are stored as an HMAC so events can be correlated without keeping the raw address.
 */
final class AuditLog
{
    private const SECRET_KEY_PATTERN = '/password|token|secret|code|key|signature/i';

    /** @param array<string, mixed> $metadata */
    public function record(
        string $action,
        ?Workspace $workspace = null,
        ?Model $subject = null,
        array $metadata = [],
        ?User $actor = null,
    ): AuditEvent {
        $actor ??= Auth::user() instanceof User ? Auth::user() : null;
        $requestId = Context::get('request_id');
        $ip = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip();

        return AuditEvent::query()->create([
            'workspace_id' => $workspace?->getKey(),
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject ? Str::snake(class_basename($subject)) : null,
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'request_id' => is_string($requestId) ? $requestId : null,
            'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
            'metadata' => self::redact($metadata),
            'occurred_at' => now(),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $metadata
     * @return array<array-key, mixed>
     */
    private static function redact(array $metadata): array
    {
        foreach ($metadata as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY_PATTERN, $key) === 1) {
                $metadata[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $metadata[$key] = self::redact($value);
            }
        }

        return $metadata;
    }
}
