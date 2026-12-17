<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $location_id
 * @property string|null $provider_review_id
 * @property string $type
 * @property string $message
 * @property string|null $actor_id
 * @property Carbon $created_at
 */
final class GbpEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'business_review_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
