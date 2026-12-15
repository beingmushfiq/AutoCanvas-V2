<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $provider
 * @property string $waba_id
 * @property string $name
 * @property string|null $encrypted_token
 * @property string|null $token_key_version
 * @property string $status
 * @property string|null $last_error
 * @property string|null $connected_by
 * @property Carbon $created_at
 */
final class WaAccount extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_business_accounts';

    protected $guarded = [];

    protected $attributes = ['status' => 'connected'];

    protected function casts(): array
    {
        return [];
    }
}
