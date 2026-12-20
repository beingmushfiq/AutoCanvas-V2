<?php

declare(strict_types=1);

namespace App\Modules\Crm\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $brand_id
 * @property string|null $company_id
 * @property string|null $owner_id
 * @property string $full_name
 * @property string|null $email_normalized
 * @property string|null $phone_e164
 * @property string $lifecycle
 * @property string|null $source
 * @property string|null $source_ref
 * @property array<string, mixed>|null $attribution
 * @property int $score
 * @property list<array{signal: string, points: int, detail: string}>|null $score_factors
 * @property bool $consent_marketing
 * @property string|null $merged_into_id
 * @property Carbon $created_at
 * @property-read CrmCompany|null $company
 */
final class CrmContact extends Model
{
    use HasUuids;

    protected $table = 'crm_contacts';

    protected $guarded = [];

    protected $attributes = ['lifecycle' => 'lead', 'score' => 0, 'consent_marketing' => false];

    protected function casts(): array
    {
        return [
            'attribution' => 'array',
            'score' => 'integer',
            'score_factors' => 'array',
            'consent_marketing' => 'boolean',
        ];
    }

    /** @return BelongsTo<CrmCompany, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(CrmCompany::class, 'company_id');
    }

    /** @return HasMany<CrmContactIdentity, $this> */
    public function identities(): HasMany
    {
        return $this->hasMany(CrmContactIdentity::class, 'contact_id');
    }

    /** @return HasMany<CrmDeal, $this> */
    public function deals(): HasMany
    {
        return $this->hasMany(CrmDeal::class, 'contact_id');
    }

    /** @return HasMany<CrmTimelineEvent, $this> */
    public function timeline(): HasMany
    {
        return $this->hasMany(CrmTimelineEvent::class, 'contact_id');
    }
}
