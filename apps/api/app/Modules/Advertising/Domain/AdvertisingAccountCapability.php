<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $account_id
 * @property string $provider
 * @property string $api_product
 * @property string $resource_type
 * @property string $operation
 * @property string $state
 * @property string|null $required_permission
 * @property string $api_version
 * @property string|null $restriction_reason
 * @property Carbon|null $verified_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingAccountCapability extends Model
{
    use HasUuids;

    protected $table = 'advertising_account_capabilities';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    /** @return BelongsTo<AdvertisingAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(AdvertisingAccount::class, 'account_id');
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'provider' => $this->provider,
            'api_product' => $this->api_product,
            'resource_type' => $this->resource_type,
            'operation' => $this->operation,
            'state' => $this->state,
            'required_permission' => $this->required_permission,
            'api_version' => $this->api_version,
            'restriction_reason' => $this->restriction_reason,
            'verified_at' => $this->verified_at?->toIso8601String(),
        ];
    }
}
