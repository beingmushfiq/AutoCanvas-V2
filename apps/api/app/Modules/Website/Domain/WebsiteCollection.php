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
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class WebsiteCollection extends Model
{
    use HasUuids;

    protected $table = 'website_collections';

    protected $guarded = [];
}
