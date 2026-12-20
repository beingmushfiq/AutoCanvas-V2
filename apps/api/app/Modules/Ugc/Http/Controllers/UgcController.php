<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Http\Controllers;

use App\Modules\Content\Domain\ContentItem;
use App\Modules\Media\Application\MediaLibrary;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Ugc\Application\CampaignService;
use App\Modules\Ugc\Application\DeliverableService;
use App\Modules\Ugc\Application\RightsService;
use App\Modules\Ugc\Application\UgcAccess;
use App\Modules\Ugc\Application\UgcPresenter;
use App\Modules\Ugc\Domain\UgcCampaign;
use App\Modules\Ugc\Domain\UgcCreator;
use App\Modules\Ugc\Domain\UgcDeliverable;
use App\Modules\Ugc\Domain\UgcParticipant;
use App\Modules\Ugc\Domain\UgcPaymentMilestone;
use App\Modules\Ugc\Domain\UgcRightsGrant;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class UgcController
{
    public function __construct(
        private readonly CampaignService $campaigns,
        private readonly RightsService $rights,
        private readonly DeliverableService $deliverables,
        private readonly UgcAccess $access,
        private readonly UgcPresenter $present,
    ) {}

    public function catalog(): JsonResponse
    {
        $list = fn (string $key): array => collect((array) config($key))->map(fn ($label, $k): array => ['key' => (string) $k, 'label' => (string) $label])->values()->all();

        return new JsonResponse(['data' => ['channels' => $list('ugc.channels'), 'content_classes' => $list('ugc.content_classes'), 'release_kinds' => $list('ugc.release_kinds')]]);
    }

    /** Active creator licences ending soon or already expired (E16-06 expiry dashboard). */
    public function expiringRights(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $days = max(1, min(365, (int) $request->query('days', '30')));
        $cutoff = now()->startOfDay()->addDays($days);
        $grants = UgcRightsGrant::query()
            ->with(['campaign', 'creator'])
            ->where('workspace_id', $ctx->workspace->id)
            ->where('status', 'active')
            ->whereDate('ends_on', '<=', $cutoff->toDateString())
            ->orderBy('ends_on')
            ->limit(100)
            ->get();

        $today = now()->startOfDay();

        return new JsonResponse(['data' => $grants->map(function (UgcRightsGrant $g) use ($today): array {
            $ends = $g->ends_on->startOfDay();
            $remaining = (int) $today->diffInDays($ends, false);
            $status = $remaining < 0 ? 'expired' : ($remaining <= 14 ? 'expiring_soon' : 'active');

            return [
                'id' => $g->id,
                'campaign_id' => $g->campaign_id,
                'campaign_name' => $g->campaign->name,
                'creator_name' => $g->creator->name,
                'channels' => $g->channels,
                'ends_on' => $g->ends_on->toDateString(),
                'days_remaining' => $remaining,
                'status' => $status,
            ];
        })->all()]);
    }

    /** Approved UGC video deliverables ready for video-capable publishing connectors (D-137). */
    public function libraryVideos(WorkspaceContext $ctx): JsonResponse
    {
        $deliverables = UgcDeliverable::query()
            ->with(['creator', 'campaign', 'currentRevision'])
            ->where('workspace_id', $ctx->workspace->id)
            ->where('status', 'approved')
            ->get()
            ->filter(function (UgcDeliverable $d): bool {
                $assetId = $d->currentRevision?->media_asset_id;
                if ($assetId === null) {
                    return false;
                }
                $mime = MediaAsset::query()->whereKey($assetId)->value('mime_type');

                return is_string($mime) && str_starts_with($mime, 'video/');
            })
            ->values();

        return new JsonResponse(['data' => $deliverables->map(fn (UgcDeliverable $d): array => $this->present->deliverable($d, true))->all()]);
    }

    /** Tracks posts and publishing destinations using an approved UGC deliverable's library asset. */
    public function usage(WorkspaceContext $ctx, Workspace $workspace, string $deliverable): JsonResponse
    {
        $model = $this->find(UgcDeliverable::class, $deliverable, $ctx);
        $assetId = $model->library_asset_id;
        if ($assetId === null) {
            return new JsonResponse(['data' => []]);
        }
        $items = ContentItem::query()
            ->where('workspace_id', $ctx->workspace->id)
            ->with(['currentVersion', 'destinations'])
            ->get()
            ->filter(function (ContentItem $item) use ($assetId): bool {
                $mediaIds = $item->currentVersion->media_ids ?? [];

                return is_array($mediaIds) && in_array($assetId, $mediaIds, true);
            })
            ->values();

        return new JsonResponse(['data' => $items->map(fn (ContentItem $item): array => [
            'content_id' => $item->id,
            'title' => $item->title,
            'status' => $item->status,
            'destinations' => $item->destinations->map(fn (PublishingDestination $d): array => [
                'id' => $d->id,
                'provider' => (string) ($d->provider_key ?? 'social'),
                'status' => $d->status,
                'scheduled_at' => $d->scheduled_at->toIso8601String(),
                'published_at' => $d->published_at?->toIso8601String(),
            ])->all(),
        ])->all()]);
    }

    // --- Creator directory (ugc.manage) ---

    public function creators(WorkspaceContext $ctx): JsonResponse
    {
        $creators = UgcCreator::query()->where('workspace_id', $ctx->workspace->id)->orderBy('name')->get();

        return new JsonResponse(['data' => $creators->map(fn (UgcCreator $c): array => $this->present->creator($c))->all()]);
    }

    public function storeCreator(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $creator = $this->campaigns->saveCreator($ctx, null, $this->creatorData($request, true));

        return new JsonResponse(['data' => $this->present->creator($creator)], 201);
    }

    public function updateCreator(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $creator): JsonResponse
    {
        $this->find(UgcCreator::class, $creator, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $model = $this->find(UgcCreator::class, $creator, $ctx);

        return new JsonResponse(['data' => $this->present->creator($this->campaigns->saveCreator($ctx, $model, $this->creatorData($request, false)))]);
    }

    // --- Campaigns (ugc.manage) ---

    public function campaigns(WorkspaceContext $ctx): JsonResponse
    {
        $list = UgcCampaign::query()->with('brand')->where('workspace_id', $ctx->workspace->id)->orderByDesc('created_at')->get();

        return new JsonResponse(['data' => $list->map(fn (UgcCampaign $c): array => $this->present->campaign($c, true))->all()]);
    }

    public function storeCampaign(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $campaign = $this->campaigns->saveCampaign($ctx, null, $this->campaignData($request, true));

        return new JsonResponse(['data' => $this->present->campaign($campaign, true)], 201);
    }

    public function showCampaign(WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $model = $this->find(UgcCampaign::class, $campaign, $ctx);
        $participants = UgcParticipant::query()->with('creator')->where('campaign_id', $model->id)->where('status', '!=', 'removed')->orderBy('created_at')->get();

        return new JsonResponse(['data' => $this->present->campaign($model, true) + [
            'participants' => $participants->map(fn (UgcParticipant $p): array => $this->present->participant($p, true))->all(),
        ]]);
    }

    public function updateCampaign(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $model = $this->find(UgcCampaign::class, $campaign, $ctx);

        return new JsonResponse(['data' => $this->present->campaign($this->campaigns->saveCampaign($ctx, $model, $this->campaignData($request, false)), true)]);
    }

    public function openCampaign(WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->campaign($this->campaigns->open($ctx, $this->find(UgcCampaign::class, $campaign, $ctx)), true)]);
    }

    public function closeCampaign(WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->campaign($this->campaigns->close($ctx, $this->find(UgcCampaign::class, $campaign, $ctx)), true)]);
    }

    public function invite(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $this->find(UgcCampaign::class, $campaign, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate(['creator_id' => ['required', 'uuid'], 'fee' => ['sometimes', 'nullable', 'integer', 'min:0']]);
        $participant = $this->campaigns->invite($ctx, $this->find(UgcCampaign::class, $campaign, $ctx), $this->find(UgcCreator::class, (string) $data['creator_id'], $ctx), isset($data['fee']) ? (int) $data['fee'] : null);

        return new JsonResponse(['data' => $this->present->participant($participant, true)], 201);
    }

    public function updateParticipant(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $participant): JsonResponse
    {
        $this->find(UgcParticipant::class, $participant, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate(['fee' => ['sometimes', 'nullable', 'integer', 'min:0'], 'status' => ['sometimes', Rule::in(['removed'])]]);
        /** @var array{fee?: int|null, status?: string} $data */
        $model = $this->find(UgcParticipant::class, $participant, $ctx);

        return new JsonResponse(['data' => $this->present->participant($this->campaigns->updateParticipant($ctx, $model, $data), true)]);
    }

    public function proposeRights(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $this->find(UgcCampaign::class, $campaign, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate([
            'creator_id' => ['required', 'uuid'], 'channels' => ['required', 'array'], 'channels.*' => ['string'], 'territories' => ['required', 'array'], 'territories.*' => ['string', 'max:20'],
            'starts_on' => ['required', 'date'], 'ends_on' => ['required', 'date', 'after_or_equal:starts_on'], 'paid_usage' => ['sometimes', 'boolean'],
            'whitelisting' => ['sometimes', 'boolean'], 'exclusive_until' => ['sometimes', 'nullable', 'date'], 'edits_allowed' => ['sometimes', 'boolean'],
            'sublicensing' => ['sometimes', 'boolean'], 'signed_outside' => ['sometimes', 'boolean'], 'evidence_asset_id' => ['sometimes', 'nullable', 'uuid'],
        ]);
        $grant = $this->rights->propose($ctx, $this->find(UgcCampaign::class, $campaign, $ctx), $data);

        return new JsonResponse(['data' => $this->present->grant($grant, true)], 201);
    }

    public function revokeRights(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $grant): JsonResponse
    {
        $this->find(UgcRightsGrant::class, $grant, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        return new JsonResponse(['data' => $this->present->grant($this->rights->revoke($ctx, $this->find(UgcRightsGrant::class, $grant, $ctx), (string) $data['reason']), true)]);
    }

    public function addRelease(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $this->find(UgcCampaign::class, $campaign, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate([
            'creator_id' => ['required', 'uuid'], 'kind' => ['required', 'string'], 'subject' => ['required', 'string', 'max:160'],
            'evidence_asset_id' => ['sometimes', 'nullable', 'uuid'], 'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        /** @var array{creator_id: string, kind: string, subject: string, evidence_asset_id?: string|null, note?: string|null} $data */
        return new JsonResponse(['data' => $this->present->release($this->rights->addRelease($ctx, $this->find(UgcCampaign::class, $campaign, $ctx), $data))], 201);
    }

    public function addMilestone(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $this->find(UgcCampaign::class, $campaign, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate(['creator_id' => ['required', 'uuid'], 'label' => ['required', 'string', 'max:120'], 'amount' => ['required', 'integer', 'min:1'], 'due_on' => ['sometimes', 'nullable', 'date']]);

        /** @var array{creator_id: string, label: string, amount: int, due_on?: string|null} $data */
        return new JsonResponse(['data' => $this->present->milestone($this->campaigns->addMilestone($ctx, $this->find(UgcCampaign::class, $campaign, $ctx), $data), true)], 201);
    }

    public function updateMilestone(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $milestone): JsonResponse
    {
        $this->find(UgcPaymentMilestone::class, $milestone, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate([
            'status' => ['required', Rule::in(['paid_external', 'cancelled'])], 'paid_on' => ['sometimes', 'nullable', 'date'],
            'payment_reference' => ['sometimes', 'nullable', 'string', 'max:120'], 'evidence_asset_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        /** @var array{status: string, paid_on?: string|null, payment_reference?: string|null, evidence_asset_id?: string|null} $data */
        return new JsonResponse(['data' => $this->present->milestone($this->campaigns->updateMilestone($ctx, $this->find(UgcPaymentMilestone::class, $milestone, $ctx), $data), true)]);
    }

    // --- Deliverables (both sides; creators see only their own) ---

    public function deliverables(WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $model = $this->find(UgcCampaign::class, $campaign, $ctx);
        $manager = $this->access->manages($ctx);
        $query = UgcDeliverable::query()->where('campaign_id', $model->id)->orderByDesc('updated_at');
        if (! $manager) {
            $query->where('creator_id', $this->access->participation($ctx, $model)->creator_id);
        }

        return new JsonResponse(['data' => $query->get()->map(fn (UgcDeliverable $d): array => $this->present->deliverable($d, $manager))->all()]);
    }

    public function showDeliverable(WorkspaceContext $ctx, Workspace $workspace, string $deliverable): JsonResponse
    {
        $model = $this->find(UgcDeliverable::class, $deliverable, $ctx);
        $this->access->ensureCanSee($ctx, $model);

        return new JsonResponse(['data' => $this->present->deliverable($model, $this->access->manages($ctx), true)]);
    }

    public function submit(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $this->find(UgcCampaign::class, $campaign, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate([
            'title' => ['required', 'string', 'min:1', 'max:160'], 'media_asset_id' => ['required', 'uuid'], 'content_class' => ['required', 'string'],
            'disclosure' => ['sometimes', 'nullable', 'string', 'max:120'], 'is_testimonial' => ['sometimes', 'boolean'],
            'substantiation' => ['sometimes', 'nullable', 'string', 'max:2000'], 'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        /** @var array{title: string, media_asset_id: string, content_class: string, disclosure?: string|null, is_testimonial?: bool, substantiation?: string|null, note?: string|null} $data */
        $deliverable = $this->deliverables->submit($ctx, $this->find(UgcCampaign::class, $campaign, $ctx), $data);

        return new JsonResponse(['data' => $this->present->deliverable($deliverable, false, true)], 201);
    }

    public function revise(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $deliverable): JsonResponse
    {
        $this->find(UgcDeliverable::class, $deliverable, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate(['media_asset_id' => ['required', 'uuid'], 'note' => ['sometimes', 'nullable', 'string', 'max:1000']]);
        $model = $this->deliverables->revise($ctx, $this->find(UgcDeliverable::class, $deliverable, $ctx), (string) $data['media_asset_id'], isset($data['note']) ? (string) $data['note'] : null);

        return new JsonResponse(['data' => $this->present->deliverable($model, false, true)]);
    }

    public function comment(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $deliverable): JsonResponse
    {
        $this->find(UgcDeliverable::class, $deliverable, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000'], 'at_seconds' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:86400']]);
        $model = $this->find(UgcDeliverable::class, $deliverable, $ctx);
        $this->deliverables->comment($ctx, $model, (string) $data['body'], isset($data['at_seconds']) ? (int) $data['at_seconds'] : null);

        return new JsonResponse(['data' => $this->present->deliverable($model->refresh(), $this->access->manages($ctx), true)], 201);
    }

    public function decide(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $deliverable, string $decision): JsonResponse
    {
        $model = $this->find(UgcDeliverable::class, $deliverable, $ctx);
        $message = in_array($decision, ['request-changes', 'reject'], true)
            ? (string) $request->validate(['message' => ['required', 'string', 'min:3', 'max:2000']])['message'] : '';
        match ($decision) {
            'approve' => $this->deliverables->approve($ctx, $model),
            'request-changes' => $this->deliverables->requestChanges($ctx, $model, $message),
            'reject' => $this->deliverables->reject($ctx, $model, $message),
            default => $this->deliverables->addToLibrary($ctx, $model),
        };

        return new JsonResponse(['data' => $this->present->deliverable($model->refresh(), true, true)]);
    }

    // --- Files: creator submissions and rights evidence ---

    public function startUpload(Request $request, WorkspaceContext $ctx, MediaLibrary $library, Workspace $workspace, ?string $campaign = null): JsonResponse
    {
        if ($campaign !== null) {
            $this->find(UgcCampaign::class, $campaign, $ctx); // look up first
        }
        $data = $request->validate(['filename' => ['required', 'string', 'max:255'], 'content_type' => ['required', 'string', 'max:100'], 'size_bytes' => ['required', 'integer', 'min:1']]);
        $brandId = null;
        if ($campaign !== null) {
            $model = $this->find(UgcCampaign::class, $campaign, $ctx);
            $this->access->participation($ctx, $model, mustHaveAccepted: true);
            $brandId = $model->brand_id;
        }
        /** @var array{filename: string, content_type: string, size_bytes: int} $data */
        $result = $library->startUpload($ctx, $data + ['brand_id' => $brandId], $campaign !== null ? 'ugc' : 'evidence');

        return new JsonResponse(['data' => ['file' => $this->present->fileOf($result['asset']), 'upload' => $result['upload']]], 201);
    }

    public function completeUpload(WorkspaceContext $ctx, MediaLibrary $library, Workspace $workspace, string $file): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->fileOf($library->complete($ctx, $this->ownFile($ctx, $file)))]);
    }

    public function showFile(WorkspaceContext $ctx, Workspace $workspace, string $file): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->fileOf($this->ownFile($ctx, $file))]);
    }

    // --- Creator portal (ugc.submit) ---

    public function myCampaigns(WorkspaceContext $ctx): JsonResponse
    {
        $creator = $this->access->creatorFor($ctx);
        $participants = $creator === null ? collect() : UgcParticipant::query()->with(['campaign.brand', 'creator'])->where('creator_id', $creator->id)
            ->whereIn('status', ['invited', 'accepted'])->whereHas('campaign', fn ($q) => $q->where('status', '!=', 'draft'))->orderByDesc('created_at')->get();

        return new JsonResponse(['data' => $participants->map(fn (UgcParticipant $p): array => [
            'campaign' => $this->present->campaign($p->campaign, false), 'participation' => $this->present->participant($p, false),
        ])->values()->all()]);
    }

    public function myCampaign(WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $model = $this->find(UgcCampaign::class, $campaign, $ctx);
        $participant = $this->access->participation($ctx, $model);

        return new JsonResponse(['data' => ['campaign' => $this->present->campaign($model, false), 'participation' => $this->present->participant($participant, false)]]);
    }

    public function respond(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $this->find(UgcCampaign::class, $campaign, $ctx); // look up first: another workspace's id is a 404 whatever the body
        $data = $request->validate(['accept' => ['required', 'boolean']]);
        $model = $this->find(UgcCampaign::class, $campaign, $ctx);
        $participant = $this->campaigns->respond($ctx, $model, (bool) $data['accept']);

        return new JsonResponse(['data' => ['campaign' => $this->present->campaign($model, false), 'participation' => $this->present->participant($participant, false)]]);
    }

    public function acceptRights(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $grant): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->grant($this->rights->accept($ctx, $this->find(UgcRightsGrant::class, $grant, $ctx), $request), false)]);
    }

    /** A file the caller may handle: their own upload, or (for managers) any submission or evidence file. */
    private function ownFile(WorkspaceContext $ctx, string $id): MediaAsset
    {
        $asset = MediaAsset::query()->where('workspace_id', $ctx->workspace->id)->whereIn('origin', ['ugc', 'evidence'])->whereKey($id)->first();
        $visible = $asset !== null && ($asset->uploaded_by === $ctx->user->id || $this->access->manages($ctx));
        if (! $visible || ($asset->origin === 'evidence' && ! $this->access->manages($ctx))) {
            throw new ApiException('not_found', 'Not found.', 404);
        }

        return $asset;
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function find(string $class, string $id, WorkspaceContext $ctx): Model
    {
        $model = $class::query()->where('workspace_id', $ctx->workspace->id)->whereKey($id)->first();

        return $model ?? throw new ApiException('not_found', 'Not found.', 404);
    }

    /** @return array<string, mixed> */
    private function creatorData(Request $request, bool $creating): array
    {
        $r = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'name' => [$r, 'string', 'min:1', 'max:120'], 'email' => [$r, 'email:rfc', 'max:191'], 'handle' => ['sometimes', 'nullable', 'string', 'max:80'],
            'country' => ['sometimes', 'nullable', 'string', 'size:2'], 'languages' => ['sometimes', 'array', 'max:10'], 'languages.*' => ['string', 'max:20'],
            'niches' => ['sometimes', 'array', 'max:10'], 'niches.*' => ['string', 'max:40'], 'portfolio_url' => ['sometimes', 'nullable', 'url:https', 'max:2048'],
            'rate_note' => ['sometimes', 'nullable', 'string', 'max:255'], 'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', Rule::in(['active', 'archived'])],
        ]);
    }

    /** @return array<string, mixed> */
    private function campaignData(Request $request, bool $creating): array
    {
        $r = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'brand_id' => [$r, 'uuid'], 'name' => [$r, 'string', 'min:1', 'max:120'], 'objective' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'audience' => ['sometimes', 'nullable', 'string', 'max:2000'], 'product' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'key_messages' => ['sometimes', 'array', 'max:10'], 'key_messages.*' => ['string', 'max:300'], 'platforms' => ['sometimes', 'array', 'max:10'], 'platforms.*' => ['string', 'max:40'],
            'deliverables' => ['sometimes', 'array', 'max:20'], 'deliverables.*.kind' => ['required', Rule::in(['video', 'photo'])], 'deliverables.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'deliverables.*.duration_seconds' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:600'], 'deliverables.*.aspect_ratio' => ['sometimes', 'nullable', 'string', 'max:10'],
            'deliverables.*.notes' => ['sometimes', 'nullable', 'string', 'max:500'], 'creator_brief' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'budget' => ['sometimes', 'nullable', 'integer', 'min:0'], 'currency' => ['sometimes', 'string', 'size:3'], 'deadline' => ['sometimes', 'nullable', 'date'],
            'rights' => ['sometimes', 'array'], 'rights.channels' => ['sometimes', 'array'], 'rights.channels.*' => ['string', Rule::in(array_keys((array) config('ugc.channels')))],
            'rights.territories' => ['sometimes', 'array'], 'rights.territories.*' => ['string', 'max:20'], 'rights.term_days' => ['sometimes', 'integer', 'min:0', 'max:3650'],
            'rights.paid_usage' => ['sometimes', 'boolean'], 'rights.exclusivity_days' => ['sometimes', 'integer', 'min:0', 'max:3650'], 'rights.edits_allowed' => ['sometimes', 'boolean'],
        ]);
    }
}
