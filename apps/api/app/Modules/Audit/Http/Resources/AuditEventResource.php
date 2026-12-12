<?php

declare(strict_types=1);

namespace App\Modules\Audit\Http\Resources;

use App\Modules\Audit\Domain\AuditEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditEvent */
final class AuditEventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var AuditEvent $e */
        $e = $this->resource;

        return [
            'id' => $e->id,
            'action' => $e->action,
            'actor' => $e->actor ? ['id' => $e->actor->id, 'name' => $e->actor->name] : null,
            'subject_type' => $e->subject_type,
            'subject_id' => $e->subject_id,
            'request_id' => $e->request_id,
            'metadata' => (object) $e->metadata,
            'occurred_at' => $e->occurred_at->toIso8601String(),
        ];
    }
}
