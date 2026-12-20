<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Paid advertising lead linked cleanly to canonical Stage 19 CRM via CrmSyncPort.
 *
 * @property string $id
 * @property string $workspace_id
 * @property string|null $campaign_id
 * @property string|null $crm_contact_id
 * @property string $provider
 * @property string $external_lead_id
 * @property string $full_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $form_name
 * @property string $status
 * @property string|null $notes
 * @property Carbon $submitted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingLead extends Model
{
    use HasUuids;

    protected $table = 'advertising_leads';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
    }

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'campaign_id' => $this->campaign_id,
            'crm_contact_id' => $this->crm_contact_id,
            'provider' => $this->provider,
            'external_lead_id' => $this->external_lead_id,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'form_name' => $this->form_name,
            'status' => $this->status,
            'notes' => $this->notes,
            'submitted_at' => $this->submitted_at->toIso8601String(),
        ];
    }
}
