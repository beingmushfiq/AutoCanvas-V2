<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $social_account_id
 * @property string $capability_key
 * @property string $status
 * @property string|null $reason
 * @property list<string> $required_scopes
 * @property Carbon $checked_at
 * @property Carbon|null $expires_at
 */
class AccountCapability extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['required_scopes' => 'array', 'checked_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
