<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Deduplicated conversion event storing ONLY SHA-256 hashed PII.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string|null $tracking_id
 * @property string $provider
 * @property string $event_id
 * @property string $event_name
 * @property int|null $value_minor
 * @property string|null $currency
 * @property string|null $email_sha256
 * @property string|null $phone_sha256
 * @property bool $consent_granted
 * @property Carbon $occurred_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingConversionEvent extends Model
{
    use HasUuids;

    protected $table = 'advertising_conversion_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'value_minor' => 'integer',
            'consent_granted' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'event_id' => $this->event_id,
            'event_name' => $this->event_name,
            'value_minor' => $this->value_minor,
            'currency' => $this->currency,
            'email_sha256' => $this->email_sha256,
            'phone_sha256' => $this->phone_sha256,
            'consent_granted' => $this->consent_granted,
            'occurred_at' => $this->occurred_at->toIso8601String(),
        ];
    }
}
