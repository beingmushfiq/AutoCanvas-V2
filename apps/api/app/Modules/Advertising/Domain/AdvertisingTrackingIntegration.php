<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $provider
 * @property string $integration_type
 * @property string $external_tag_id
 * @property string|null $domain
 * @property string|null $attribution_window
 * @property bool $consent_required
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingTrackingIntegration extends Model
{
    use HasUuids;

    protected $table = 'advertising_tracking_integrations';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['consent_required' => 'boolean'];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'integration_type' => $this->integration_type,
            'external_tag_id' => $this->external_tag_id,
            'domain' => $this->domain,
            'attribution_window' => $this->attribution_window,
            'consent_required' => $this->consent_required,
            'status' => $this->status,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
