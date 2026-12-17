<?php

declare(strict_types=1);

namespace App\Modules\Website\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $project_id
 * @property string $from_path
 * @property string $to
 * @property int $status_code
 */
final class WebsiteRedirect extends Model
{
    use HasUuids;

    protected $table = 'website_redirects';

    protected $guarded = [];

    protected $attributes = ['status_code' => 301];

    protected function casts(): array
    {
        return ['status_code' => 'integer'];
    }
}
