<?php

declare(strict_types=1);

namespace App\Modules\Media\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Media\Jobs\DeleteMediaFiles;
use App\Modules\Media\Jobs\ProcessMediaAsset;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Str;

/**
 * Direct-to-storage uploads: the API checks the request and signs a short-lived URL, the browser
 * uploads, then a queued job inspects the real bytes before anything is marked ready.
 */
final class MediaLibrary
{
    public function __construct(private readonly MediaStorage $storage, private readonly AuditLog $audit) {}

    public function usageBytes(string $workspaceId): int
    {
        return (int) MediaAsset::query()->where('workspace_id', $workspaceId)->sum('size_bytes');
    }

    /**
     * @param  array{filename: string, content_type: string, size_bytes: int, brand_id?: string|null}  $data
     * @return array{asset: MediaAsset, upload: array{method: string, url: string, headers: array<string, string>, expires_at: string}}
     */
    public function startUpload(WorkspaceContext $ctx, array $data, string $origin = 'library'): array
    {
        $max = (int) config("media.origins.{$origin}.max_bytes", config('media.max_bytes'));
        if ($data['size_bytes'] > $max) {
            throw new ApiException('media.too_large', 'This file is too large. The limit is '.intdiv($max, 1024 * 1024).' MB.', 422, [
                'fields' => ['size_bytes' => ['The file is larger than the limit.']],
            ]);
        }
        $quota = (int) config('media.workspace_quota_bytes');
        if ($this->usageBytes($ctx->workspace->id) + $data['size_bytes'] > $quota) {
            throw new ApiException('media.quota_exceeded', 'This workspace has used its media storage allowance. Delete files to make room.', 422, [
                'quota_bytes' => $quota,
            ]);
        }
        $brandId = $this->brandIdInWorkspace($ctx, $data['brand_id'] ?? null);

        $asset = new MediaAsset;
        $asset->id = (string) Str::uuid7();
        $asset->fill([
            'workspace_id' => $ctx->workspace->id,
            'brand_id' => $brandId,
            'uploaded_by' => $ctx->user->id,
            'storage_key' => MediaAsset::keyFor($ctx->workspace->id, $asset->id),
            'filename' => self::displayName($data['filename']),
            'declared_mime' => $data['content_type'],
            'size_bytes' => $data['size_bytes'],
        ]);
        $asset->origin = $origin;
        $asset->save();

        $expires = now()->addMinutes((int) config('media.upload_url_ttl_minutes'));
        $signed = $this->storage->presignUpload($asset->storage_key, $data['content_type'], $expires);

        return ['asset' => $asset, 'upload' => ['method' => 'PUT', ...$signed, 'expires_at' => $expires->toIso8601String()]];
    }

    public function complete(WorkspaceContext $ctx, MediaAsset $asset): MediaAsset
    {
        if ($asset->status !== MediaAsset::PENDING) {
            throw new ApiException('media.not_pending', 'This upload has already been completed.', 409);
        }
        $asset->update(['status' => MediaAsset::PROCESSING]);
        ProcessMediaAsset::dispatch($asset->id);
        $this->audit->record('media.uploaded', $ctx->workspace, $asset, ['filename' => $asset->filename]);

        return $asset;
    }

    /** @param array<string, mixed> $data */
    public function update(WorkspaceContext $ctx, MediaAsset $asset, array $data): MediaAsset
    {
        if (array_key_exists('brand_id', $data)) {
            $data['brand_id'] = $this->brandIdInWorkspace($ctx, is_string($data['brand_id']) ? $data['brand_id'] : null);
        }
        $asset->fill(array_intersect_key($data, array_flip(['alt_text', 'rights_status', 'brand_id'])))->save();

        return $asset;
    }

    public function delete(WorkspaceContext $ctx, MediaAsset $asset): void
    {
        $keys = [$asset->storage_key, ...$asset->renditions()->pluck('storage_key')->all()];
        Brand::query()->where('logo_asset_id', $asset->id)->update(['logo_asset_id' => null]);
        $asset->delete(); // soft delete: gone from the library at once
        DeleteMediaFiles::dispatch(array_values(array_map('strval', $keys)));
        $this->audit->record('media.deleted', $ctx->workspace, $asset, ['filename' => $asset->filename]);
    }

    private function brandIdInWorkspace(WorkspaceContext $ctx, ?string $brandId): ?string
    {
        if ($brandId === null) {
            return null;
        }
        if (! Brand::query()->where('workspace_id', $ctx->workspace->id)->whereKey($brandId)->exists()) {
            // Another workspace's brand looks exactly like a missing one.
            throw new ApiException('media.unknown_brand', 'Choose a brand from this workspace.', 422, [
                'fields' => ['brand_id' => ['Choose a brand from this workspace.']],
            ]);
        }

        return $brandId;
    }

    /** Keeps the name readable but harmless for display: no paths, control characters or markup. */
    private static function displayName(string $filename): string
    {
        $name = basename(str_replace('\\', '/', $filename));
        $name = (string) preg_replace('/[\x00-\x1F\x7F<>:"|?*]/u', '', $name);

        return Str::limit(trim($name) !== '' ? trim($name) : 'upload', 200, '');
    }
}
