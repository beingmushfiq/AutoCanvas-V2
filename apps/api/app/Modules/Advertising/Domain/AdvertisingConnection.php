<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $provider
 * @property string|null $external_user_id
 * @property string|null $label
 * @property string|null $access_token_encrypted
 * @property string|null $refresh_token_encrypted
 * @property list<string>|null $scopes
 * @property Carbon|null $token_expires_at
 * @property string $status
 * @property string|null $last_error
 * @property string|null $connected_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingConnection extends Model
{
    use HasUuids;

    protected $table = 'advertising_connections';

    protected $guarded = [];

    protected $hidden = ['access_token_encrypted', 'refresh_token_encrypted'];

    protected function casts(): array
    {
        return [
            'access_token_encrypted' => 'encrypted',
            'refresh_token_encrypted' => 'encrypted',
            'scopes' => 'array',
            'token_expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, $this> */
    public function connector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by');
    }

    /** @return HasMany<AdvertisingAccount, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(AdvertisingAccount::class, 'connection_id');
    }
}
