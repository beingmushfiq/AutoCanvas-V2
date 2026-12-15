<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Domain;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A page/profile/channel exposed by a connection, optionally attached to a brand.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $connection_id
 * @property string|null $brand_id
 * @property string $provider_key
 * @property string $provider_account_id
 * @property string $account_type
 * @property string $display_name
 * @property string|null $username
 * @property string|null $avatar_url
 * @property string $status
 * @property Carbon|null $automation_paused_at
 * @property-read SocialConnection $connection
 * @property-read Collection<int, AccountCapability> $capabilities
 */
class SocialAccount extends Model
{
    use HasUuids;

    protected $guarded = [];

    /** @return BelongsTo<SocialConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(SocialConnection::class, 'connection_id');
    }

    /** @return HasMany<AccountCapability, $this> */
    public function capabilities(): HasMany
    {
        return $this->hasMany(AccountCapability::class);
    }
}
