<?php

declare(strict_types=1);

namespace App\Modules\Website\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $project_id
 * @property string $release_id
 * @property string $type
 * @property string $message
 * @property string|null $reason
 * @property string|null $actor_id
 * @property Carbon $created_at
 */
final class WebsiteReleaseEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'website_release_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
