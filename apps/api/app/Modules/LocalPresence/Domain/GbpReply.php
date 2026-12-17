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
 * @property string|null $review_id
 * @property string $provider_review_id
 * @property string $text
 * @property string $status
 * @property list<array{code: string, severity: string, message: string}> $checks
 * @property string|null $ai_generation_id
 * @property string|null $created_by
 * @property string|null $approved_by
 * @property Carbon|null $approved_at
 * @property string|null $consent_by
 * @property Carbon|null $consent_at
 * @property Carbon|null $submitted_at
 * @property string|null $moderation_state
 * @property string|null $policy_reason
 * @property Carbon $created_at
 */
final class GbpReply extends Model
{
    use HasUuids;

    protected $table = 'business_review_replies';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['checks' => 'array', 'approved_at' => 'datetime', 'consent_at' => 'datetime', 'submitted_at' => 'datetime'];
    }
}
