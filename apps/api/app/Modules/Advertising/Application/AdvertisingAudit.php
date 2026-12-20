<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Application;

use App\Modules\Advertising\Domain\AdvertisingAuditLog;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Support\Facades\Request;

final class AdvertisingAudit
{
    /** @param array<string, mixed>|null $metadata */
    public static function record(
        Workspace $workspace,
        ?User $actor,
        string $action,
        ?string $targetType = null,
        ?string $targetId = null,
        ?array $metadata = null,
    ): AdvertisingAuditLog {
        $requestId = Request::header('X-Request-Id');

        return AdvertisingAuditLog::query()->create([
            'workspace_id' => $workspace->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'metadata' => $metadata,
            'request_id' => is_string($requestId) && $requestId !== '' ? substr($requestId, 0, 80) : null,
            'occurred_at' => now(),
        ]);
    }
}
