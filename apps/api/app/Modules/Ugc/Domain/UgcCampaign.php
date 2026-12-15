<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Domain;

use App\Modules\Brands\Domain\Brand;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $brand_id
 * @property string $name
 * @property string $status
 * @property string|null $objective
 * @property string|null $audience
 * @property string|null $product
 * @property list<string> $key_messages
 * @property list<string> $platforms
 * @property list<array<string, mixed>> $deliverables
 * @property string|null $creator_brief
 * @property int|null $budget
 * @property string $currency
 * @property Carbon|null $deadline
 * @property array<string, mixed> $rights
 * @property Carbon|null $opened_at
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property-read Brand $brand
 */
final class UgcCampaign extends Model
{
    use HasUuids;

    protected $table = 'ugc_campaigns';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'currency' => 'USD'];

    protected function casts(): array
    {
        return ['key_messages' => 'array', 'platforms' => 'array', 'deliverables' => 'array', 'rights' => 'array', 'deadline' => 'date', 'opened_at' => 'datetime', 'budget' => 'integer'];
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
