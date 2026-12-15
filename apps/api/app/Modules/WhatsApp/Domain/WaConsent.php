<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $contact_id
 * @property string $purpose
 * @property string $status
 * @property string $method
 * @property string|null $source
 * @property string|null $notice_version
 * @property string|null $language
 * @property string|null $evidence
 * @property string|null $recorded_by
 * @property Carbon $occurred_at
 * @property Carbon $created_at
 */
final class WaConsent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'whatsapp_consent_records';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
