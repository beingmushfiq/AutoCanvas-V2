<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Domain;

use App\Modules\Identity\Domain\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * An OAuth authorization of one provider identity in one workspace. Credentials live separately
 * in oauth_credentials and are never loaded into API responses.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $provider_key
 * @property string $provider_subject_id
 * @property string $display_name
 * @property string|null $connected_by
 * @property string $status
 * @property list<string> $scopes
 * @property Carbon|null $token_expires_at
 * @property Carbon|null $last_validated_at
 * @property string|null $last_error
 * @property Carbon $created_at
 * @property-read OAuthCredential|null $credential
 * @property-read Collection<int, SocialAccount> $accounts
 * @property-read User|null $connector
 */
class SocialConnection extends Model
{
    use HasUuids;

    public const ACTIVE = 'active';

    public const NEEDS_REAUTH = 'needs_reauthorization';

    public const REVOKED = 'revoked';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'token_expires_at' => 'datetime', 'last_validated_at' => 'datetime'];
    }

    /** @return HasOne<OAuthCredential, $this> */
    public function credential(): HasOne
    {
        return $this->hasOne(OAuthCredential::class, 'connection_id');
    }

    /** @return HasMany<SocialAccount, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class, 'connection_id');
    }

    /** @return BelongsTo<User, $this> */
    public function connector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }
}
