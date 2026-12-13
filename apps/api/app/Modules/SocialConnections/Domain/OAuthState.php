<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $state_hash
 * @property string $workspace_id
 * @property string $user_id
 * @property string|null $brand_id
 * @property string $provider_key
 * @property string $code_verifier encrypted
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 */
class OAuthState extends Model
{
    use HasUuids;

    protected $table = 'oauth_states';

    protected $guarded = [];

    protected $hidden = ['code_verifier'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
