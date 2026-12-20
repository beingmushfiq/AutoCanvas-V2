<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $account_id
 * @property string $provider
 * @property string $name
 * @property string $audience_type
 * @property string|null $consent_basis
 * @property string $status
 * @property array<string, mixed>|null $lookalike_spec
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingAudience extends Model
{
    use HasUuids;

    protected $table = 'advertising_audiences';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['lookalike_spec' => 'array'];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'account_id' => $this->account_id,
            'provider' => $this->provider,
            'name' => $this->name,
            'audience_type' => $this->audience_type,
            'consent_basis' => $this->consent_basis,
            'status' => $this->status,
            'lookalike_spec' => $this->lookalike_spec,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
