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
 * @property string $hostname
 * @property string $status
 * @property string $encrypted_token
 * @property Carbon $token_expires_at
 * @property Carbon|null $verified_at
 * @property string $ssl_status
 * @property bool $is_primary
 * @property string|null $last_error
 * @property Carbon|null $checked_at
 * @property Carbon $created_at
 */
final class WebsiteDomain extends Model
{
    use HasUuids;

    protected $table = 'website_domains';

    protected $guarded = [];

    protected $attributes = ['status' => 'pending', 'ssl_status' => 'none', 'is_primary' => false];

    protected function casts(): array
    {
        return ['token_expires_at' => 'datetime', 'verified_at' => 'datetime', 'checked_at' => 'datetime', 'is_primary' => 'boolean'];
    }
}
