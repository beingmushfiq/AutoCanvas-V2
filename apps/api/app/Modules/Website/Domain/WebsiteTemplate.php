<?php

declare(strict_types=1);

namespace App\Modules\Website\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $name
 * @property string $kind
 * @property string|null $description
 * @property list<array<string, mixed>> $sections
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class WebsiteTemplate extends Model
{
    use HasUuids;

    protected $table = 'website_templates';

    protected $guarded = [];

    protected $attributes = ['kind' => 'page'];

    protected function casts(): array
    {
        return ['sections' => 'array'];
    }
}
