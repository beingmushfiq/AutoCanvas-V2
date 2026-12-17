<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $connection_id
 * @property string $provider_location_id
 * @property string $title
 * @property bool $verified
 * @property bool $managed
 * @property string|null $brand_id
 * @property string|null $group_name
 * @property string|null $manager_id
 * @property array<string, mixed>|null $profile
 * @property Carbon|null $retrieved_at
 * @property Carbon|null $retention_expires_at
 * @property Carbon $created_at
 */
final class GbpLocation extends Model
{
    use HasUuids;

    protected $table = 'business_locations';

    protected $guarded = [];

    protected $attributes = ['verified' => false, 'managed' => false];

    protected function casts(): array
    {
        return ['verified' => 'boolean', 'managed' => 'boolean', 'profile' => 'array', 'retrieved_at' => 'datetime', 'retention_expires_at' => 'datetime'];
    }
}
