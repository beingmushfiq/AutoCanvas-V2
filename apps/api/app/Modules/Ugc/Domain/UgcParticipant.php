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
 * @property string $status
 * @property int|null $fee
 * @property string|null $invited_by
 * @property Carbon|null $responded_at
 * @property Carbon $created_at
 * @property-read UgcCreator $creator
 * @property-read UgcCampaign $campaign
 */
final class UgcParticipant extends Model
{
    use HasUuids;

    protected $table = 'ugc_participants';

    protected $guarded = [];

    protected $attributes = ['status' => 'invited'];

    protected function casts(): array
    {
        return ['fee' => 'integer', 'responded_at' => 'datetime'];
    }

    /** @return BelongsTo<UgcCreator, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(UgcCreator::class);
    }

    /** @return BelongsTo<UgcCampaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(UgcCampaign::class);
    }
}
