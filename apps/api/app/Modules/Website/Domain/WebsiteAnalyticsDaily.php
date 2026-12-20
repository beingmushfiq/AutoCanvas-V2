<?php

declare(strict_types=1);

namespace App\Modules\Website\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Daily aggregate pageview counts with no cookies, IP addresses or user-agent fingerprinting.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $project_id
 * @property string $day
 * @property string $path
 * @property string $referrer_host
 * @property int $views
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class WebsiteAnalyticsDaily extends Model
{
    use HasUuids;

    protected $table = 'website_analytics_daily';

    protected $guarded = [];

    protected $attributes = ['referrer_host' => '', 'views' => 0];

    protected function casts(): array
    {
        return ['views' => 'integer'];
    }
}
