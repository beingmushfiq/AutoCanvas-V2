<?php

declare(strict_types=1);

namespace App\Modules\Website\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $brand_id
 * @property string $name
 * @property string $slug
 * @property string $site_type
 * @property string $locale
 * @property string|null $client_name
 * @property array<string, mixed> $brief
 * @property array<string, string> $theme
 * @property string|null $hosting_provider
 * @property string|null $hosting_site_id
 * @property string|null $encrypted_hosting_token
 * @property string|null $hosting_key_version
 * @property string|null $staging_url
 * @property string|null $live_release_id
 * @property string|null $health_status
 * @property string|null $health_error
 * @property Carbon|null $health_checked_at
 * @property string $maintenance_plan
 * @property Carbon|null $next_review_on
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class WebsiteProject extends Model
{
    use HasUuids;

    protected $table = 'website_projects';

    protected $guarded = [];

    protected $attributes = ['maintenance_plan' => 'none', 'locale' => 'en'];

    protected function casts(): array
    {
        return ['brief' => 'array', 'theme' => 'array', 'health_checked_at' => 'datetime', 'next_review_on' => 'date'];
    }
}
