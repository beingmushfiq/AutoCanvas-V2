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
 * @property list<array{key: string, label: string, type: string, required: bool, options?: list<string>}> $fields
 * @property string|null $consent_text
 * @property string $success_message
 * @property string $status
 * @property Carbon $created_at
 */
final class WebsiteForm extends Model
{
    use HasUuids;

    protected $table = 'website_forms';

    protected $guarded = [];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return ['fields' => 'array'];
    }
}
