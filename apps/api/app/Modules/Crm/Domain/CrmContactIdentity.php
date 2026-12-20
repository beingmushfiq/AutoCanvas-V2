<?php

declare(strict_types=1);

namespace App\Modules\Crm\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $contact_id
 * @property string $channel
 * @property string $external_id
 * @property string|null $label
 * @property array<string, mixed>|null $metadata
 */
final class CrmContactIdentity extends Model
{
    use HasUuids;

    protected $table = 'crm_contact_identities';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }
}
