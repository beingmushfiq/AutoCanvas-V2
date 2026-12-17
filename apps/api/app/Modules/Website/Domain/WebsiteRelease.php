<?php

declare(strict_types=1);

namespace App\Modules\Website\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $workspace_id
 * @property string $project_id
 * @property int $number
 * @property string $provider
 * @property string $status
 * @property string|null $provider_deploy_id
 * @property string|null $url
 * @property string $storage_key
 * @property string $checksum_sha256
 * @property int $size_bytes
 * @property list<array{path: string, sha256: string, size: int}> $manifest
 * @property list<array{from: string, to: string, status: int}> $redirects
 * @property list<array{page_id: string, path: string, title: string, revision_id: string, revision_number: int}> $pages
 * @property list<array{severity: string, code: string, message: string}> $findings
 * @property string|null $note
 * @property string|null $error
 * @property int $attempts
 * @property string|null $created_by
 * @property Carbon|null $ready_at
 * @property Carbon $created_at
 */
final class WebsiteRelease extends Model
{
    use HasUuids;

    protected $table = 'website_releases';

    protected $guarded = [];

    protected $attributes = ['status' => 'building', 'attempts' => 0];

    protected function casts(): array
    {
        return ['manifest' => 'array', 'redirects' => 'array', 'pages' => 'array', 'findings' => 'array', 'number' => 'integer', 'size_bytes' => 'integer', 'attempts' => 'integer', 'ready_at' => 'datetime'];
    }
}
