<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string|null $campaign_id
 * @property string $provider
 * @property string $action_type
 * @property string $title
 * @property string $evidence
 * @property string $confidence
 * @property string $risk
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class AdvertisingOptimizationRecommendation extends Model
{
    use HasUuids;

    protected $table = 'advertising_optimization_recommendations';

    protected $guarded = [];

    /** @return array<string, mixed> */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'campaign_id' => $this->campaign_id,
            'provider' => $this->provider,
            'action_type' => $this->action_type,
            'title' => $this->title,
            'evidence' => $this->evidence,
            'confidence' => $this->confidence,
            'risk' => $this->risk,
            'status' => $this->status,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
