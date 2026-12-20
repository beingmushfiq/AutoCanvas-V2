<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Neutral, manual-share review-request campaign template (no gating, no incentives).
 *
 * @property string $id
 * @property string $workspace_id
 * @property string $location_id
 * @property string $name
 * @property string $message
 * @property string $review_url
 * @property int $sent_count
 * @property string $status
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class ReviewRequestCampaign extends Model
{
    use HasUuids;

    protected $table = 'review_request_campaigns';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'sent_count' => 0];

    protected function casts(): array
    {
        return ['sent_count' => 'integer'];
    }
}
