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
 * @property string $collection_id
 * @property string $slug
 * @property string $title
 * @property string|null $summary
 * @property string $body
 * @property string|null $author_name
 * @property string $status
 * @property Carbon|null $publish_at
 * @property Carbon|null $published_at
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class WebsiteCollectionEntry extends Model
{
    use HasUuids;

    protected $table = 'website_collection_entries';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['publish_at' => 'datetime', 'published_at' => 'datetime'];
    }
}
