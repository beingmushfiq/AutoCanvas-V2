<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Domain;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Encrypted tokens. Hidden from serialization so a stray toArray()/json can't leak them.
 *
 * @property string $connection_id
 * @property string $encrypted_access_token
 * @property string|null $encrypted_refresh_token
 * @property string $key_version
 * @property Carbon|null $token_expires_at
 * @property Carbon|null $refreshed_at
 */
class OAuthCredential extends Model
{
    protected $table = 'oauth_credentials';

    protected $primaryKey = 'connection_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['encrypted_access_token', 'encrypted_refresh_token'];

    protected function casts(): array
    {
        return ['token_expires_at' => 'datetime', 'refreshed_at' => 'datetime'];
    }
}
