<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $phone_number_id
 * @property string $template_id
 * @property string $name
 * @property list<string> $audience_tags
 * @property list<string> $variables
 * @property string $status
 * @property array<string, int>|null $summary
 * @property Carbon|null $launched_at
 * @property string|null $launched_by
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property-read WaTemplate $template
 * @property-read WaNumber $number
 */
final class WaCampaign extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_campaigns';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['audience_tags' => 'array', 'variables' => 'array', 'summary' => 'array', 'launched_at' => 'datetime'];
    }

    /** @return BelongsTo<WaTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(WaTemplate::class, 'template_id');
    }

    /** @return BelongsTo<WaNumber, $this> */
    public function number(): BelongsTo
    {
        return $this->belongsTo(WaNumber::class, 'phone_number_id');
    }
}
