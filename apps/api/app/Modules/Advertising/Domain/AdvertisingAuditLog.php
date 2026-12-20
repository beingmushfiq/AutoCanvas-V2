<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only audit log for advertising operations. Updates and deletes throw.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string|null $actor_id
 * @property string $action
 * @property string|null $target_type
 * @property string|null $target_id
 * @property array<string, mixed>|null $metadata
 * @property string|null $request_id
 * @property Carbon $occurred_at
 * @property-read User|null $actor
 */
final class AdvertisingAuditLog extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'advertising_audit_logs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Advertising audit logs are append-only.'));
        self::deleting(static fn () => throw new LogicException('Advertising audit logs are append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'actor_name' => $this->actor?->name,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'request_id' => $this->request_id,
            'occurred_at' => $this->occurred_at->toIso8601String(),
        ];
    }
}
