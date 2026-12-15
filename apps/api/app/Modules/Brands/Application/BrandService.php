<?php

declare(strict_types=1);

namespace App\Modules\Brands\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Brands\Domain\BrandProfile;
use App\Modules\Brands\Domain\BrandProfileVersion;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Brand details are plain records; the profile is versioned. At most one draft exists per brand;
 * approving it freezes it and supersedes the previous approved version.
 */
final class BrandService
{
    public function __construct(private readonly AuditLog $audit, private readonly Entitlements $entitlements) {}

    /** @param array<string, mixed> $data */
    public function create(WorkspaceContext $ctx, array $data): Brand
    {
        return DB::transaction(function () use ($ctx, $data): Brand {
            Workspace::query()->whereKey($ctx->workspace->id)->lockForUpdate()->first();
            $this->entitlements->ensure($ctx->workspace, 'brands');
            $brand = Brand::query()->create([
                ...array_intersect_key($data, array_flip(['name', 'description', 'website_url', 'category', 'primary_locale', 'timezone'])),
                'workspace_id' => $ctx->workspace->id,
                'slug' => $this->uniqueSlug($ctx->workspace->id, (string) $data['name']),
                'primary_locale' => $data['primary_locale'] ?? $ctx->workspace->locale,
                'timezone' => $data['timezone'] ?? $ctx->workspace->timezone,
                'created_by' => $ctx->user->id,
            ]);
            $profile = BrandProfile::empty();
            $brand->profileVersions()->create([
                'workspace_id' => $ctx->workspace->id,
                'version' => 1,
                'status' => BrandProfileVersion::DRAFT,
                'revision' => 1,
                'profile' => $profile,
                'checksum' => BrandProfile::checksum($profile),
                'created_by' => $ctx->user->id,
            ]);
            $this->audit->record('brand.created', $ctx->workspace, $brand, ['name' => $brand->name]);

            return $brand;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(WorkspaceContext $ctx, Brand $brand, array $data): Brand
    {
        if (array_key_exists('logo_asset_id', $data) && $data['logo_asset_id'] !== null) {
            $logo = MediaAsset::query()->where('workspace_id', $ctx->workspace->id)->whereKey($data['logo_asset_id'])->first();
            if (! $logo || $logo->status !== MediaAsset::READY) {
                throw new ApiException('brand.invalid_logo', 'Choose a ready image from this workspace\'s media library.', 422, [
                    'fields' => ['logo_asset_id' => ['Choose a ready image from the media library.']],
                ]);
            }
        }

        $brand->fill($data);
        $changes = array_diff_key($brand->getDirty(), ['updated_at' => true]);
        $brand->save();
        if ($changes !== []) {
            $action = ($changes['status'] ?? null) === 'archived' ? 'brand.archived' : 'brand.updated';
            $this->audit->record($action, $ctx->workspace, $brand, ['fields' => array_keys($changes)]);
        }

        return $brand;
    }

    /** @param array<string, mixed> $profileInput */
    public function saveDraft(WorkspaceContext $ctx, Brand $brand, int $revision, array $profileInput, ?string $summary): BrandProfileVersion
    {
        return DB::transaction(function () use ($ctx, $brand, $revision, $profileInput, $summary): BrandProfileVersion {
            Brand::query()->whereKey($brand->id)->lockForUpdate()->first();
            $draft = $brand->draftProfile()->first();
            $profile = BrandProfile::normalize($profileInput);

            if (! $draft) {
                if ($revision !== 0) {
                    throw $this->conflict(0);
                }
                $next = (int) $brand->profileVersions()->max('version') + 1;
                $draft = $brand->profileVersions()->create([
                    'workspace_id' => $ctx->workspace->id,
                    'version' => $next,
                    'status' => BrandProfileVersion::DRAFT,
                    'revision' => 1,
                    'profile' => $profile,
                    'checksum' => BrandProfile::checksum($profile),
                    'change_summary' => $summary,
                    'created_by' => $ctx->user->id,
                ]);
            } else {
                if ($draft->revision !== $revision) {
                    throw $this->conflict($draft->revision);
                }
                $draft->update([
                    'profile' => $profile,
                    'checksum' => BrandProfile::checksum($profile),
                    'revision' => $draft->revision + 1,
                    'change_summary' => $summary ?? $draft->change_summary,
                ]);
            }

            return $draft->refresh();
        });
    }

    public function approveDraft(WorkspaceContext $ctx, Brand $brand, int $revision): BrandProfileVersion
    {
        return DB::transaction(function () use ($ctx, $brand, $revision): BrandProfileVersion {
            Brand::query()->whereKey($brand->id)->lockForUpdate()->first();
            $draft = $brand->draftProfile()->first();
            if (! $draft) {
                throw new ApiException('brand.no_draft', 'There is no draft to approve.', 409);
            }
            if ($draft->revision !== $revision) {
                throw $this->conflict($draft->revision);
            }
            $unconfirmed = $draft->unconfirmedFactCount();
            if ($unconfirmed > 0) {
                throw new ApiException(
                    'brand.unconfirmed_facts',
                    'Confirm or remove facts taken from outside sources before approving.',
                    422,
                    ['unconfirmed_facts' => $unconfirmed],
                );
            }

            $brand->profileVersions()->where('status', BrandProfileVersion::APPROVED)->get()
                ->each(fn (BrandProfileVersion $v) => $v->update(['status' => BrandProfileVersion::SUPERSEDED]));
            $draft->update(['status' => BrandProfileVersion::APPROVED, 'approved_by' => $ctx->user->id, 'approved_at' => now()]);
            $brand->forceFill(['approved_profile_version_id' => $draft->id])->save();
            $this->audit->record('brand.profile_approved', $ctx->workspace, $brand, [
                'version' => $draft->version,
                'checksum' => $draft->checksum,
            ]);

            return $draft->refresh();
        });
    }

    public function discardDraft(WorkspaceContext $ctx, Brand $brand): void
    {
        $draft = $brand->draftProfile()->first();
        if (! $draft) {
            return;
        }
        $draft->delete();
        $this->audit->record('brand.draft_discarded', $ctx->workspace, $brand, ['version' => $draft->version]);
    }

    private function conflict(int $current): ApiException
    {
        return new ApiException(
            'brand.draft_conflict',
            'Someone else changed this draft since you opened it. Reload to see their changes.',
            409,
            ['current_revision' => $current],
        );
    }

    private function uniqueSlug(string $workspaceId, string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'brand', 120, '');
        $slug = $base;
        for ($i = 2; Brand::query()->where('workspace_id', $workspaceId)->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
