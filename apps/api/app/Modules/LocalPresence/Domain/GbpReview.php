<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $location_id
 * @property string $provider_review_id
 * @property string|null $reviewer_name
 * @property int $rating
 * @property string|null $comment
 * @property Carbon $reviewed_at
 * @property array{comment: string, state: string, policy_reason: string|null, updated_at: string}|null $provider_reply
 * @property string|null $assigned_to
 * @property Carbon|null $sla_due_at
 * @property list<string>|null $themes
 * @property Carbon $retrieved_at
 * @property Carbon $retention_expires_at
 * @property Carbon $created_at
 */
final class GbpReview extends Model
{
    use HasUuids;

    protected $table = 'business_reviews';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'reviewed_at' => 'datetime', 'provider_reply' => 'array', 'sla_due_at' => 'datetime', 'themes' => 'array', 'retrieved_at' => 'datetime', 'retention_expires_at' => 'datetime'];
    }
}
