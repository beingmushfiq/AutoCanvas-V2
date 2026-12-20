<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $campaign_id
 * @property string $creator_id
 * @property list<string> $channels
 * @property list<string> $territories
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property bool $paid_usage
 * @property bool $whitelisting
 * @property Carbon|null $exclusive_until
 * @property bool $edits_allowed
 * @property bool $sublicensing
 * @property string $status
 * @property string|null $evidence_asset_id
 * @property Carbon|null $accepted_at
 * @property string|null $accepted_by
 * @property array<string, string>|null $acceptance_evidence
 * @property string|null $recorded_by
 * @property Carbon|null $revoked_at
 * @property string|null $revoked_reason
 * @property Carbon|null $expiry_notified_at
 * @property Carbon $created_at
 * @property-read UgcCampaign $campaign
 * @property-read UgcCreator $creator
 */
final class UgcRightsGrant extends Model
{
    use HasUuids;

    protected $table = 'ugc_rights_grants';

    protected $guarded = [];

    protected $attributes = ['status' => 'proposed', 'paid_usage' => false, 'whitelisting' => false, 'edits_allowed' => false, 'sublicensing' => false];

    protected function casts(): array
    {
        return ['channels' => 'array', 'territories' => 'array', 'starts_on' => 'date', 'ends_on' => 'date', 'exclusive_until' => 'date', 'paid_usage' => 'boolean', 'whitelisting' => 'boolean', 'edits_allowed' => 'boolean', 'sublicensing' => 'boolean', 'accepted_at' => 'datetime', 'acceptance_evidence' => 'array', 'revoked_at' => 'datetime', 'expiry_notified_at' => 'datetime'];
    }

    /** @return BelongsTo<UgcCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(UgcCampaign::class, 'campaign_id');
    }

    /** @return BelongsTo<UgcCreator, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(UgcCreator::class, 'creator_id');
    }
}
