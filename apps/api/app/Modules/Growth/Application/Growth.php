<?php

declare(strict_types=1);

namespace App\Modules\Growth\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentVersion;
use App\Modules\Growth\Domain\GrowthPlan;
use App\Modules\Growth\Domain\GrowthPlanItem;
use App\Modules\LocalPresence\Domain\GbpLocation;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Ugc\Domain\UgcCampaign;
use App\Modules\Ugc\Domain\UgcDeliverable;
use App\Modules\Ugc\Domain\UgcRightsGrant;
use App\Modules\Website\Domain\WebsitePage;
use App\Modules\Website\Domain\WebsitePageRevision;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Str;

/**
 * Cross-service orchestration (E18-01 – E18-03): the brand service map, growth plans that
 * reference other modules' work by ID, the shared asset rights register and the activity center.
 * Everything is read through the owning module's data and filtered by its permissions.
 */
final class Growth
{
    /** Audit action prefixes per service, for the activity center. */
    private const ACTIVITY = [
        'content' => ['content.', 'publishing.'],
        'ugc_campaign' => ['ugc.'],
        'whatsapp_campaign' => ['whatsapp.'],
        'website' => ['website.'],
        'gbp_location' => ['gbp.'],
    ];

    public function __construct(private readonly AuditLog $audit) {}

    // --- E18-01 Service map ---

    /**
     * For each brand (and "unassigned"), the channels it runs on, by service, limited to what the
     * person may see.
     *
     * @return array{services: list<string>, brands: list<array{id: string|null, name: string, channels: array<string, list<array<string, mixed>>>, content: int}>}
     */
    public function map(WorkspaceContext $ctx, ?string $brandId): array
    {
        $ws = $ctx->workspace->id;
        $services = array_values(array_filter(ServiceRegistry::visibleServices($ctx), fn (string $s): bool => ServiceRegistry::SERVICES[$s]['channel']));
        $brands = Brand::query()->where('workspace_id', $ws)->when($brandId !== null, fn ($q) => $q->whereKey($brandId))->orderBy('name')->get(['id', 'name']);
        $rows = [];
        foreach ([...$brands->map(fn (Brand $b): array => ['id' => (string) $b->id, 'name' => (string) $b->name])->all(), ...($brandId === null ? [['id' => null, 'name' => '']] : [])] as $b) {
            $channels = [];
            foreach ($services as $service) {
                $class = ServiceRegistry::SERVICES[$service]['class'];
                $query = $class::query()->where('workspace_id', $ws);
                if ($service === 'gbp_location') {
                    $query->where('managed', true);
                }
                $b['id'] === null ? $query->whereNull('brand_id') : $query->where('brand_id', $b['id']);
                $channels[$service] = array_values($query->limit(100)->get()->map(fn ($m): array => ServiceRegistry::describe($service, $m))->all());
            }
            $content = ContentItem::query()->where('workspace_id', $ws)->when($b['id'] !== null, fn ($q) => $q->where('brand_id', $b['id']), fn ($q) => $q->whereRaw('1 = 0'))->count();
            if ($b['id'] === null && array_sum(array_map('count', $channels)) === 0) {
                continue; // nothing unassigned
            }
            $rows[] = ['id' => $b['id'], 'name' => $b['name'], 'channels' => $channels, 'content' => $content];
        }

        return ['services' => $services, 'brands' => $rows];
    }

    // --- E18-02 Plans ---

    /** @param array<string, mixed> $data */
    public function savePlan(WorkspaceContext $ctx, ?GrowthPlan $plan, array $data): GrowthPlan
    {
        if (array_key_exists('brand_id', $data) && $data['brand_id'] !== null && ! Brand::query()->where('workspace_id', $ctx->workspace->id)->whereKey($data['brand_id'])->exists()) {
            throw new ApiException('validation_failed', 'Choose a brand from this workspace.', 422, ['fields' => ['brand_id' => ['Choose a brand from this workspace.']]]);
        }
        $plan ??= new GrowthPlan(['workspace_id' => $ctx->workspace->id, 'created_by' => $ctx->user->id]);
        $plan->fill(array_intersect_key($data, array_flip(['name', 'brand_id', 'goal', 'starts_on', 'ends_on', 'status'])));
        if ($plan->starts_on !== null && $plan->ends_on !== null && $plan->ends_on->lt($plan->starts_on)) {
            throw new ApiException('validation_failed', 'The plan must end after it starts.', 422, ['fields' => ['ends_on' => ['End after the start date.']]]);
        }
        $new = ! $plan->exists;
        $plan->save();
        $this->audit->record($new ? 'growth.plan_created' : 'growth.plan_updated', $ctx->workspace, $plan, ['fields' => array_keys($data)], $ctx->user);

        return $plan;
    }

    public function addItem(WorkspaceContext $ctx, GrowthPlan $plan, string $service, string $refId, ?string $note): GrowthPlanItem
    {
        if (! (ServiceRegistry::SERVICES[$service]['plannable'] ?? false) || ! ServiceRegistry::visible($ctx, $service)) {
            throw new ApiException('validation_failed', 'Choose something you can see from one of the services.', 422, ['fields' => ['service' => ['Not available to you.']]]);
        }
        // References must point at this workspace's own objects.
        if (ServiceRegistry::find($service, $ctx->workspace->id, $refId) === null) {
            throw new ApiException('validation_failed', 'That item isn\'t in this workspace.', 422, ['fields' => ['ref_id' => ['Not found in this workspace.']]]);
        }
        if (GrowthPlanItem::query()->where('plan_id', $plan->id)->where('service', $service)->where('ref_id', $refId)->exists()) {
            throw new ApiException('growth.already_in_plan', 'That item is already in the plan.', 409);
        }

        return GrowthPlanItem::query()->create([
            'workspace_id' => $ctx->workspace->id, 'plan_id' => $plan->id, 'service' => $service, 'ref_id' => $refId,
            'note' => $note !== null ? Str::limit(trim($note), 300, '') : null, 'position' => (int) GrowthPlanItem::query()->where('plan_id', $plan->id)->max('position') + 1,
        ]);
    }

    /**
     * The plan's items with each object's current state, read live from its module. Items the
     * person can't see, or whose object was deleted, are reported without details.
     *
     * @return list<array<string, mixed>>
     */
    public function items(WorkspaceContext $ctx, GrowthPlan $plan): array
    {
        $out = [];
        foreach (GrowthPlanItem::query()->where('plan_id', $plan->id)->orderBy('position')->get() as $item) {
            $visible = ServiceRegistry::visible($ctx, $item->service);
            $object = $visible ? ServiceRegistry::find($item->service, $ctx->workspace->id, $item->ref_id) : null;
            $out[] = ['id' => $item->id, 'service' => $item->service, 'ref_id' => $item->ref_id, 'note' => $item->note,
                'state' => ! $visible ? 'hidden' : ($object === null ? 'missing' : 'ok'), 'object' => $object !== null ? ServiceRegistry::describe($item->service, $object) : null];
        }

        return $out;
    }

    /**
     * Objects that can be added to a plan, for the picker.
     *
     * @return list<array<string, mixed>>
     */
    public function candidates(WorkspaceContext $ctx, string $service, ?string $brandId): array
    {
        if (! (ServiceRegistry::SERVICES[$service]['plannable'] ?? false) || ! ServiceRegistry::visible($ctx, $service)) {
            return [];
        }
        $class = ServiceRegistry::SERVICES[$service]['class'];

        return array_values($class::query()->where('workspace_id', $ctx->workspace->id)->latest('created_at')->limit(100)->get()
            ->map(fn ($m): array => ServiceRegistry::describe($service, $m))
            ->filter(fn (array $d): bool => $brandId === null || $d['brand_id'] === $brandId)->all());
    }

    // --- E18-02 Shared asset and rights register ---

    /**
     * Library assets with their rights and where they are used across services, so a restriction
     * found in one place is visible everywhere (SERVICE_INTEGRATION_MATRIX.md §6).
     *
     * @return list<array<string, mixed>>
     */
    public function assets(WorkspaceContext $ctx, ?string $brandId): array
    {
        $ws = $ctx->workspace->id;
        $assets = MediaAsset::query()->where('workspace_id', $ws)->where('origin', 'library')
            ->when($brandId !== null, fn ($q) => $q->where(fn ($w) => $w->where('brand_id', $brandId)->orWhereNull('brand_id')))
            ->orderByDesc('created_at')->limit(200)->get();
        $ids = $assets->pluck('id')->all();

        // Posts: current versions that attach the asset.
        $inContent = [];
        foreach (ContentItem::query()->where('workspace_id', $ws)->whereNotNull('current_version_id')->pluck('current_version_id', 'id') as $itemId => $versionId) {
            $body = ContentVersion::query()->whereKey($versionId)->value('body');
            $media = is_string($body) ? (array) (json_decode($body, true)['media_asset_ids'] ?? []) : (array) (($body['media_asset_ids'] ?? []));
            foreach (array_intersect($media, $ids) as $assetId) {
                $inContent[$assetId][] = $itemId;
            }
        }
        // Website pages: current revisions that show the asset.
        $inSites = [];
        $websites = ServiceRegistry::visible($ctx, 'website');
        if ($websites) {
            foreach (WebsitePage::query()->where('workspace_id', $ws)->whereNotNull('current_revision_id')->get(['id', 'current_revision_id']) as $page) {
                $rev = WebsitePageRevision::query()->find($page->current_revision_id);
                foreach ($rev->sections ?? [] as $s) {
                    if (is_string($s['image_id'] ?? null) && in_array($s['image_id'], $ids, true)) {
                        $inSites[$s['image_id']][] = $page->id;
                    }
                }
            }
        }

        return array_values($assets->map(function (MediaAsset $a) use ($inContent, $inSites, $websites): array {
            $licence = null;
            if ($a->ugc_deliverable_id !== null) {
                $d = UgcDeliverable::query()->find($a->ugc_deliverable_id);
                $grant = $d ? UgcRightsGrant::query()->where('campaign_id', $d->campaign_id)->where('creator_id', $d->creator_id)->where('status', 'active')->latest('accepted_at')->first() : null;
                $licence = $grant === null ? ['status' => 'missing', 'channels' => [], 'ends_on' => null]
                    : ['status' => $grant->ends_on->endOfDay()->isPast() ? 'expired' : ($grant->ends_on->lt(now()->addDays(30)) ? 'expiring' : 'active'), 'channels' => $grant->channels, 'ends_on' => $grant->ends_on->toDateString()];
            }

            return [
                'id' => $a->id, 'filename' => $a->filename, 'brand_id' => $a->brand_id, 'rights_status' => $a->rights_status, 'alt_text' => $a->alt_text,
                'disclosure' => $a->disclosure, 'ugc_licence' => $licence,
                'used_in' => ['content' => count($inContent[$a->id] ?? []), 'website_pages' => $websites ? count($inSites[$a->id] ?? []) : null],
            ];
        })->all());
    }

    // --- E18-03 Activity center ---

    /**
     * Recent actions across the services the person can see. Only the action, subject, actor and
     * time are shown: audit metadata may hold details the owning module keeps private.
     *
     * @return list<array{id: string, service: string, action: string, subject_type: string|null, subject_id: string|null, actor: string|null, at: string}>
     */
    public function activity(WorkspaceContext $ctx, ?string $service, int $limit = 100, ?string $brandId = null): array
    {
        $prefixes = [];
        foreach (self::ACTIVITY as $s => $list) {
            if (($service === null || $service === $s) && ServiceRegistry::visible($ctx, $s)) {
                foreach ($list as $p) {
                    $prefixes[$p] = $s;
                }
            }
        }
        if ($prefixes === []) {
            return [];
        }
        $query = AuditEvent::query()->with('actor')->where('workspace_id', $ctx->workspace->id)
            ->where(function ($q) use ($prefixes): void {
                foreach (array_keys($prefixes) as $p) {
                    $q->orWhere('action', 'like', $p.'%');
                }
            });
        if ($brandId !== null) {
            $ws = $ctx->workspace->id;
            $ids = array_unique(array_merge(
                ContentItem::query()->where('workspace_id', $ws)->where('brand_id', $brandId)->pluck('id')->all(),
                UgcCampaign::query()->where('workspace_id', $ws)->where('brand_id', $brandId)->pluck('id')->all(),
                WebsiteProject::query()->where('workspace_id', $ws)->where('brand_id', $brandId)->pluck('id')->all(),
                GbpLocation::query()->where('workspace_id', $ws)->where('brand_id', $brandId)->pluck('id')->all(),
                WaNumber::query()->where('workspace_id', $ws)->where('brand_id', $brandId)->pluck('id')->all(),
                [$brandId],
            ));
            $query->whereIn('subject_id', $ids);
        }
        $events = $query->orderByDesc('occurred_at')->limit(min(200, $limit))->get();

        return array_values($events->map(function (AuditEvent $e) use ($prefixes): array {
            $svc = 'content';
            foreach ($prefixes as $p => $s) {
                if (str_starts_with($e->action, $p)) {
                    $svc = $s;
                    break;
                }
            }

            return ['id' => $e->id, 'service' => $svc, 'action' => $e->action, 'subject_type' => $e->subject_type !== null ? class_basename($e->subject_type) : null, 'subject_id' => $e->subject_id,
                'actor' => $e->actor?->name, 'at' => $e->occurred_at->toIso8601String()];
        })->all());
    }
}
