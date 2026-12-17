<?php

declare(strict_types=1);

namespace App\Modules\Website\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $page_id
 * @property int $number
 * @property string $title
 * @property list<array<string, mixed>> $sections
 * @property array<string, mixed> $seo
 * @property string|null $note
 * @property string|null $created_by
 * @property Carbon $created_at
 */
final class WebsitePageRevision extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'website_page_revisions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sections' => 'array', 'seo' => 'array', 'number' => 'integer', 'created_at' => 'datetime'];
    }
}
