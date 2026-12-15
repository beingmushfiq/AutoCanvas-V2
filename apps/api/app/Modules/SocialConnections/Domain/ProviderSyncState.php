<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Checkpoint and health for pulling one stream (inbox, analytics) from one account.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $social_account_id
 * @property string $stream
 * @property array<string, mixed>|null $cursor
 * @property Carbon|null $last_attempt_at
 * @property Carbon|null $last_success_at
 * @property Carbon|null $next_sync_at
 * @property int $failures
 * @property string|null $last_error
 */
final class ProviderSyncState extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $attributes = ['failures' => 0];

    protected function casts(): array
    {
        return ['cursor' => 'array', 'last_attempt_at' => 'datetime', 'last_success_at' => 'datetime', 'next_sync_at' => 'datetime', 'failures' => 'integer'];
    }
}
