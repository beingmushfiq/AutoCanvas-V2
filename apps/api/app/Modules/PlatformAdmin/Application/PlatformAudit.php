<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Application;

use App\Modules\Identity\Domain\User;
use App\Modules\PlatformAdmin\Domain\PlatformAuditLog;
use Illuminate\Support\Facades\Context;

/** Append-only audit writer for platform operator actions. Redacts secret-like keys and hashes IPs. */
final class PlatformAudit
{
    /** @param array<string, mixed> $metadata */
    public static function record(
        ?User $operator,
        string $action,
        ?string $targetType = null,
        ?string $targetId = null,
        ?string $reason = null,
        array $metadata = [],
    ): PlatformAuditLog {
        $ip = request()->ip();
        $ipHash = $ip !== null ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
        $requestId = Context::get('request_id');

        return PlatformAuditLog::query()->create([
            'operator_id' => $operator?->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'reason' => $reason !== null ? mb_substr(trim($reason), 0, 500) : null,
            'metadata' => self::redact($metadata),
            'request_id' => is_string($requestId) ? $requestId : null,
            'ip_hash' => $ipHash,
            'occurred_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function redact(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (preg_match('/secret|token|password|api_?key|authorization/i', (string) $k) === 1) {
                $out[$k] = '[redacted]';
            } elseif (is_array($v)) {
                $out[$k] = self::redact($v);
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }
}
