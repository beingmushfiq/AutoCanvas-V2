<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Time-bounded, reason-required operator support access grant. Never exposes raw tokens or customer messages.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $operator_id
 * @property string $reason
 * @property string $scope
 * @property Carbon $expires_at
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 */
final class SupportAccessGrant extends Model
{
    use HasUuids;

    protected $table = 'support_access_grants';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
