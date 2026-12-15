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
 * @property string $account_id
 * @property string $name
 * @property string $language
 * @property string $category
 * @property string $body
 * @property int $variable_count
 * @property list<string> $example
 * @property string $status
 * @property string|null $provider_template_id
 * @property string|null $rejection_reason
 * @property int $version
 * @property Carbon|null $submitted_at
 * @property string|null $created_by
 * @property Carbon $created_at
 * @property-read WaAccount $account
 */
final class WaTemplate extends Model
{
    use HasUuids;

    protected $table = 'whatsapp_templates';

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return ['example' => 'array', 'variable_count' => 'integer', 'version' => 'integer', 'submitted_at' => 'datetime'];
    }

    /** @return BelongsTo<WaAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(WaAccount::class, 'account_id');
    }
}
