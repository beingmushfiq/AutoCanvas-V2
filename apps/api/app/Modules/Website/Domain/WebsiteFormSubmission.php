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
 * @property string $form_id
 * @property array<string, string> $data
 * @property bool $consent_given
 * @property string|null $consent_text
 * @property string $status
 * @property string|null $ip_hash
 * @property Carbon $created_at
 */
final class WebsiteFormSubmission extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'website_form_submissions';

    protected $guarded = [];

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return ['data' => 'encrypted:array', 'consent_given' => 'boolean', 'created_at' => 'datetime'];
    }
}
