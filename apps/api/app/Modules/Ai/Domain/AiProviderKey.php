<?php

declare(strict_types=1);

namespace App\Modules\Ai\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A workspace's own provider key (BYOK). The key itself is encrypted and hidden from serialization.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $provider_key
 * @property string $encrypted_key
 * @property string $key_version
 * @property string $key_hint
 * @property string $status
 * @property Carbon|null $last_tested_at
 * @property string|null $last_error
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AiProviderKey extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $hidden = ['encrypted_key'];

    protected function casts(): array
    {
        return ['last_tested_at' => 'datetime'];
    }
}
