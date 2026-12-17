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
 * @property string $path
 * @property string $title
 * @property int $position
 * @property bool $in_nav
 * @property string $status
 * @property string|null $current_revision_id
 * @property string|null $approved_revision_id
 * @property string|null $review_note
 * @property string|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class WebsitePage extends Model
{
    use HasUuids;

    protected $table = 'website_pages';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'in_nav' => true, 'position' => 0];

    protected function casts(): array
    {
        return ['position' => 'integer', 'in_nav' => 'boolean', 'reviewed_at' => 'datetime'];
    }
}
