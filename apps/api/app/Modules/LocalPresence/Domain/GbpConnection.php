<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $provider
 * @property string $account_id
 * @property string $account_name
 * @property string $status
 * @property array<string, mixed>|null $fixture_state
 * @property string $attestation
 * @property string|null $attested_by
 * @property Carbon $attested_at
 * @property Carbon|null $last_synced_at
 * @property Carbon $created_at
 */
final class GbpConnection extends Model
{
    use HasUuids;

    protected $table = 'business_profile_connections';

    protected $guarded = [];

    protected $attributes = ['status' => 'connected'];

    protected function casts(): array
    {
        return ['fixture_state' => 'array', 'attested_at' => 'datetime', 'last_synced_at' => 'datetime'];
    }
}
