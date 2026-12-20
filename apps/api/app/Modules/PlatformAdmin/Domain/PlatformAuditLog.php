<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only audit log for platform operator actions. Updates and deletes throw.
 *
 * @property string $id
 * @property string|null $operator_id
 * @property string $action
 * @property string|null $target_type
 * @property string|null $target_id
 * @property string|null $reason
 * @property array<string, mixed>|null $metadata
 * @property string|null $request_id
 * @property string|null $ip_hash
 * @property Carbon $occurred_at
 * @property-read User|null $operator
 */
final class PlatformAuditLog extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'platform_audit_logs';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Platform audit logs are append-only.'));
        self::deleting(static fn () => throw new LogicException('Platform audit logs are append-only.'));
    }

    /** @return BelongsTo<User, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
