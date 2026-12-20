<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use App\Modules\Brands\Domain\Brand;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $connection_id
 * @property string|null $brand_id
 * @property string $provider
 * @property string $external_account_id
 * @property string $name
 * @property string $currency
 * @property string $timezone
 * @property string $status
 * @property string $health
 * @property string|null $billing_status
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $last_synced_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingAccount extends Model
{
    use HasUuids;

    protected $table = 'advertising_accounts';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<AdvertisingConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(AdvertisingConnection::class, 'connection_id');
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return HasMany<AdvertisingAccountCapability, $this> */
    public function capabilities(): HasMany
    {
        return $this->hasMany(AdvertisingAccountCapability::class, 'account_id');
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'external_account_id' => $this->external_account_id,
            'name' => $this->name,
            'currency' => $this->currency,
            'timezone' => $this->timezone,
            'status' => $this->status,
            'health' => $this->health,
            'brand_id' => $this->brand_id,
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
        ];
    }
}
