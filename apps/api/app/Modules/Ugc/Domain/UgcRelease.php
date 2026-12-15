<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $campaign_id
 * @property string $creator_id
 * @property string $kind
 * @property string $subject
 * @property string|null $evidence_asset_id
 * @property string|null $note
 * @property string|null $recorded_by
 * @property Carbon $created_at
 */
final class UgcRelease extends Model
{
    use HasUuids;

    protected $table = 'ugc_releases';

    protected $guarded = [];

    protected function casts(): array
    {
        return [];
    }
}
