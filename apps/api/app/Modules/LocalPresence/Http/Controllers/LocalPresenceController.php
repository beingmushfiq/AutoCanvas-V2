<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Http\Controllers;

use App\Modules\Identity\Domain\User;
use App\Modules\LocalPresence\Application\LocalPresence;
use App\Modules\LocalPresence\Application\PolicyGate;
use App\Modules\LocalPresence\Application\Reviews;
use App\Modules\LocalPresence\Domain\GbpChangeRequest;
use App\Modules\LocalPresence\Domain\GbpConnection;
use App\Modules\LocalPresence\Domain\GbpEvent;
use App\Modules\LocalPresence\Domain\GbpLocation;
use App\Modules\LocalPresence\Domain\GbpReply;
use App\Modules\LocalPresence\Domain\GbpReview;
use App\Modules\LocalPresence\Domain\ReviewRequestCampaign;
use App\Modules\LocalPresence\Providers\FixtureProvider;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class LocalPresenceController
{
    /** @var array<string, string|null> */
    private array $names = [];

    public function __construct(
        private readonly LocalPresence $presence,
        private readonly Reviews $reviews,
        private readonly PolicyGate $gate,
    ) {}

    // --- Overview and connection ---

    public function overview(WorkspaceContext $ctx): JsonResponse
    {
        $connection = $this->connection($ctx);
        $locations = $connection ? GbpLocation::query()->where('connection_id', $connection->id)->orderBy('title')->get() : collect();
        $managed = array_values(array_map(fn (GbpLocation $l): string => $l->id, $locations->filter(fn (GbpLocation $l): bool => $l->managed && $l->verified)->all()));

        return new JsonResponse(['data' => [
            'policy' => [
                'gate' => $this->gate->state(), 'checked_on' => (string) config('gbp.policy_checked_on'), 'providers' => $this->gate->providers(),
                'retention_days' => (int) config('gbp.retention_days'), 'manage_url' => (string) config('gbp.manage_url'),
            ],
            'connection' => $connection ? $this->connectionData($connection) : null,
            'capabilities' => $this->gate->capabilities($connection),
            'locations' => $locations->map(fn (GbpLocation $l): array => $this->location($l))->values()->all(),
            'summary' => Reviews::summary($managed),
        ]]);
    }

    public function connect(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate(['provider' => ['required', 'string'], 'attestation' => ['required', 'accepted']]);
        $attestation = 'I confirm I am authorized to manage these Business Profiles for this organization and will make changes only on purpose, one action at a time.';
        $connection = $this->presence->connect($ctx, (string) $data['provider'], $attestation);

        return new JsonResponse(['data' => $this->connectionData($connection)], 201);
    }

    public function disconnect(WorkspaceContext $ctx, Workspace $workspace, string $connection): Response
    {
        $this->presence->disconnect($ctx, $this->find(GbpConnection::class, $connection, $ctx));

        return new Response(null, 204);
    }

    public function sync(WorkspaceContext $ctx, Workspace $workspace, string $connection): JsonResponse
    {
        return new JsonResponse(['data' => $this->presence->sync($this->find(GbpConnection::class, $connection, $ctx))]);
    }

    // --- Locations and profile changes ---

    public function showLocation(WorkspaceContext $ctx, Workspace $workspace, string $location): JsonResponse
    {
        $l = $this->find(GbpLocation::class, $location, $ctx);

        return new JsonResponse(['data' => $this->location($l, true)]);
    }

    public function updateLocation(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $location): JsonResponse
    {
        $l = $this->find(GbpLocation::class, $location, $ctx);
        $data = $request->validate([
            'managed' => ['sometimes', 'boolean'],
            'brand_id' => ['sometimes', 'nullable', 'uuid'],
            'group_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'manager_id' => ['sometimes', 'nullable', 'uuid'],
            'reply_sla_hours' => ['sometimes', 'integer', 'min:1', 'max:720'],
        ]);

        return new JsonResponse(['data' => $this->location($this->presence->updateLocation($ctx, $l, $data))]);
    }

    public function draftChange(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $location): JsonResponse
    {
        $l = $this->find(GbpLocation::class, $location, $ctx);
        $data = $request->validate(['changes' => ['required', 'array'], 'note' => ['sometimes', 'nullable', 'string', 'max:500']]);

        return new JsonResponse(['data' => $this->change($this->presence->draftChange($ctx, $l, (array) $data['changes'], $data['note'] ?? null))], 201);
    }

    public function submitChange(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $change): JsonResponse
    {
        $c = $this->find(GbpChangeRequest::class, $change, $ctx);
        $request->validate(['consent' => ['required', 'accepted']]);

        return new JsonResponse(['data' => $this->change($this->presence->submitChange($ctx, $c))]);
    }

    public function discardChange(WorkspaceContext $ctx, Workspace $workspace, string $change): Response
    {
        $c = $this->find(GbpChangeRequest::class, $change, $ctx);
        if ($c->status !== 'draft') {
            throw new ApiException('gbp.not_draft', 'Only a draft can be discarded.', 409);
        }
        $c->delete();

        return new Response(null, 204);
    }

    // --- Reviews ---

    public function reviewList(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $connection = $this->connection($ctx);
        $locationIds = $connection ? GbpLocation::query()->where('connection_id', $connection->id)->where('managed', true)->where('verified', true)->pluck('id')->all() : [];
        $location = $request->query('location');
        $rating = $request->query('rating');
        $q = trim((string) $request->query('q', ''));
        $reviews = GbpReview::query()->whereIn('location_id', is_string($location) && $location !== '' ? array_intersect($locationIds, [$location]) : $locationIds)
            ->when(is_numeric($rating), fn ($query) => $query->where('rating', (int) $rating))
            ->when($request->boolean('unanswered'), fn ($query) => $query->whereNull('provider_reply'))
            ->when($q !== '', fn ($query) => $query->where('comment', 'like', '%'.addcslashes($q, '%_').'%'))
            ->orderByDesc('reviewed_at')->limit(200)->get();
        $drafts = GbpReply::query()->whereIn('review_id', $reviews->pluck('id'))->whereIn('status', ['draft', 'approved'])->pluck('status', 'review_id');

        return new JsonResponse(['data' => $reviews->map(fn (GbpReview $r): array => $this->review($r) + ['draft_status' => $drafts[$r->id] ?? null])->values()->all()]);
    }

    public function showReview(WorkspaceContext $ctx, Workspace $workspace, string $review): JsonResponse
    {
        $r = $this->find(GbpReview::class, $review, $ctx);
        $draft = GbpReply::query()->where('location_id', $r->location_id)->where('provider_review_id', $r->provider_review_id)->whereIn('status', ['draft', 'approved'])->first();
        $sent = GbpReply::query()->where('location_id', $r->location_id)->where('provider_review_id', $r->provider_review_id)->where('status', 'submitted')->latest('submitted_at')->first();

        return new JsonResponse(['data' => $this->review($r) + [
            'draft' => $draft ? $this->reply($draft) : null,
            'sent' => $sent ? $this->reply($sent) : null,
            'events' => GbpEvent::query()->where('location_id', $r->location_id)->where('provider_review_id', $r->provider_review_id)->orderByDesc('created_at')->limit(30)->get()
                ->map(fn (GbpEvent $e): array => ['type' => $e->type, 'message' => $e->message, 'actor' => $this->name($e->actor_id), 'at' => $e->created_at->toIso8601String()])->all(),
        ]]);
    }

    public function updateReview(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $review): JsonResponse
    {
        $r = $this->find(GbpReview::class, $review, $ctx);
        $data = $request->validate([
            'assigned_to' => ['sometimes', 'nullable', 'uuid'],
            'sla_due_at' => ['sometimes', 'nullable', 'date'],
            'themes' => ['sometimes', 'array', 'max:10'],
            'themes.*' => ['string', 'max:30'],
        ]);
        if (array_key_exists('assigned_to', $data) && $data['assigned_to'] !== null
            && ! WorkspaceMembership::query()->where('workspace_id', $ctx->workspace->id)->where('user_id', $data['assigned_to'])->where('status', MembershipStatus::Active)->exists()) {
            throw new ApiException('validation_failed', 'Choose an active member of this workspace.', 422, ['fields' => ['assigned_to' => ['Choose an active member of this workspace.']]]);
        }
        if (array_key_exists('themes', $data)) {
            $data['themes'] = array_values(array_unique(array_filter(array_map(fn (string $tag): string => strtolower(trim($tag)), $data['themes']))));
        }
        $r->fill($data)->save();

        return new JsonResponse(['data' => $this->review($r->refresh())]);
    }

    // --- Neutral review-request campaigns (manual-share only; no gating or incentives) ---

    public function campaigns(WorkspaceContext $ctx): JsonResponse
    {
        $rows = ReviewRequestCampaign::query()->where('workspace_id', $ctx->workspace->id)->orderByDesc('created_at')->get();

        return new JsonResponse(['data' => $rows->map(fn (ReviewRequestCampaign $c): array => $this->campaign($c))->all()]);
    }

    public function storeCampaign(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'location_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:600'],
            'review_url' => ['required', 'url:https', 'max:500'],
            'status' => ['sometimes', Rule::in(['draft', 'active', 'paused'])],
        ]);
        $this->find(GbpLocation::class, (string) $data['location_id'], $ctx);
        $this->assertNeutralMessage((string) $data['message']);
        $campaign = ReviewRequestCampaign::query()->create([
            'workspace_id' => $ctx->workspace->id,
            'location_id' => $data['location_id'],
            'name' => trim((string) $data['name']),
            'message' => trim((string) $data['message']),
            'review_url' => (string) $data['review_url'],
            'status' => $data['status'] ?? 'draft',
            'created_by' => $ctx->user->id,
        ]);

        return new JsonResponse(['data' => $this->campaign($campaign)], 201);
    }

    public function updateCampaign(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $c = $this->find(ReviewRequestCampaign::class, $campaign, $ctx);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'message' => ['sometimes', 'string', 'max:600'],
            'review_url' => ['sometimes', 'url:https', 'max:500'],
            'status' => ['sometimes', Rule::in(['draft', 'active', 'paused'])],
            'sent_count' => ['sometimes', 'integer', 'min:0'],
        ]);
        if (isset($data['message'])) {
            $this->assertNeutralMessage((string) $data['message']);
            $data['message'] = trim((string) $data['message']);
        }
        $c->fill($data)->save();

        return new JsonResponse(['data' => $this->campaign($c->refresh())]);
    }

    public function destroyCampaign(WorkspaceContext $ctx, Workspace $workspace, string $campaign): Response
    {
        $this->find(ReviewRequestCampaign::class, $campaign, $ctx)->delete();

        return new Response(null, 204);
    }

    public function draftReply(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $review): JsonResponse
    {
        $r = $this->find(GbpReview::class, $review, $ctx);
        $data = $request->validate(['text' => ['required', 'string', 'max:5000'], 'ai_generation_id' => ['sometimes', 'nullable', 'uuid']]);

        return new JsonResponse(['data' => $this->reply($this->reviews->draft($ctx, $r, (string) $data['text'], $data['ai_generation_id'] ?? null))]);
    }

    public function approveReply(WorkspaceContext $ctx, Workspace $workspace, string $reply): JsonResponse
    {
        return new JsonResponse(['data' => $this->reply($this->reviews->approve($ctx, $this->find(GbpReply::class, $reply, $ctx)))]);
    }

    public function sendReply(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $reply): JsonResponse
    {
        $r = $this->find(GbpReply::class, $reply, $ctx);
        $request->validate(['consent' => ['required', 'accepted']]);

        return new JsonResponse(['data' => $this->reply($this->reviews->send($ctx, $r))]);
    }

    public function deleteReply(WorkspaceContext $ctx, Workspace $workspace, string $review): Response
    {
        $this->reviews->deleteReply($ctx, $this->find(GbpReview::class, $review, $ctx));

        return new Response(null, 204);
    }

    /** Fixture provider only: a customer review arrives, for trying the inbox. */
    public function fixtureReview(Request $request, WorkspaceContext $ctx, FixtureProvider $fixture): JsonResponse
    {
        $connection = $this->connection($ctx);
        if ($connection === null || $connection->provider !== 'fixture') {
            throw new ApiException('gbp.not_fixture', 'Sample reviews are only for the fixture provider.', 409);
        }
        $data = $request->validate(['location_id' => ['required', 'uuid'], 'rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['sometimes', 'nullable', 'string', 'max:2000'], 'reviewer' => ['sometimes', 'nullable', 'string', 'max:80']]);
        $location = GbpLocation::query()->where('connection_id', $connection->id)->whereKey($data['location_id'])->first()
            ?? throw new ApiException('validation_failed', 'Choose one of the connected locations.', 422, ['fields' => ['location_id' => ['Choose one of the connected locations.']]]);
        $fixture->addReview($connection, $location->provider_location_id, (int) $data['rating'], (string) ($data['comment'] ?? ''), (string) ($data['reviewer'] ?? 'Sample customer'));

        return new JsonResponse(['data' => $this->presence->sync($connection)]);
    }

    // --- Presentation ---

    /** @return array<string, mixed> */
    private function connectionData(GbpConnection $c): array
    {
        return ['id' => $c->id, 'provider' => $c->provider, 'fixture' => $c->provider === 'fixture', 'account_name' => $c->account_name, 'status' => $c->status,
            'attestation' => $c->attestation, 'attested_by' => $this->name($c->attested_by), 'attested_at' => $c->attested_at->toIso8601String(), 'last_synced_at' => $c->last_synced_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function location(GbpLocation $l, bool $detail = false): array
    {
        $data = [
            'id' => $l->id, 'title' => $l->title, 'verified' => $l->verified, 'managed' => $l->managed, 'brand_id' => $l->brand_id, 'group_name' => $l->group_name,
            'manager' => $l->manager_id === null ? null : ['id' => $l->manager_id, 'name' => $this->name($l->manager_id)],
            'reply_sla_hours' => $l->reply_sla_hours,
            'profile' => $l->profile === null ? null : (object) $l->profile, 'retrieved_at' => $l->retrieved_at?->toIso8601String(), 'retention_expires_at' => $l->retention_expires_at?->toIso8601String(),
            'reviews' => $l->managed && $l->verified ? Reviews::summary([$l->id]) : null,
        ];
        if ($detail) {
            $data['health'] = LocalPresence::health($l);
            $data['changes'] = GbpChangeRequest::query()->where('location_id', $l->id)->orderByDesc('created_at')->limit(20)->get()->map(fn (GbpChangeRequest $c): array => $this->change($c))->all();
            $data['editable'] = array_keys(LocalPresence::EDITABLE);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function change(GbpChangeRequest $c): array
    {
        return ['id' => $c->id, 'location_id' => $c->location_id, 'changes' => (object) $c->changes, 'note' => $c->note, 'status' => $c->status, 'error' => $c->error,
            'created_by' => $this->name($c->created_by), 'consent_by' => $this->name($c->consent_by), 'consent_at' => $c->consent_at?->toIso8601String(), 'applied_at' => $c->applied_at?->toIso8601String(), 'created_at' => $c->created_at->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function review(GbpReview $r): array
    {
        $location = GbpLocation::query()->find($r->location_id);

        return [
            'id' => $r->id,
            'location' => ['id' => $r->location_id, 'title' => $location->title ?? ''],
            'reviewer_name' => $r->reviewer_name,
            'rating' => $r->rating,
            'comment' => $r->comment,
            'reviewed_at' => $r->reviewed_at->toIso8601String(),
            'provider_reply' => $r->provider_reply,
            'assigned_to' => $r->assigned_to,
            'assigned_name' => $this->name($r->assigned_to),
            'sla_due_at' => $r->sla_due_at?->toIso8601String(),
            'sla_breached' => $r->provider_reply === null && $r->sla_due_at !== null && $r->sla_due_at->isPast(),
            'themes' => $r->themes ?? [],
            'retrieved_at' => $r->retrieved_at->toIso8601String(),
            'retention_expires_at' => $r->retention_expires_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function campaign(ReviewRequestCampaign $c): array
    {
        return [
            'id' => $c->id,
            'location_id' => $c->location_id,
            'name' => $c->name,
            'message' => $c->message,
            'review_url' => $c->review_url,
            'sent_count' => $c->sent_count,
            'status' => $c->status,
            'fixture_only' => true,
            'created_at' => $c->created_at->toIso8601String(),
        ];
    }

    /** Block incentives and review-gating language so campaigns stay neutral and policy-safe. */
    private function assertNeutralMessage(string $message): void
    {
        $patterns = [
            '/\b(discount|coupon|gift card|voucher|cashback|freebie|reward|prize|refund)\b/i' => 'Review requests cannot offer incentives or rewards.',
            '/\b(five[- ]star|5[- ]star|only if.*happy|if you loved|positive review)\b/i' => 'Review requests must be neutral and cannot ask for a specific rating or gate unhappy customers.',
        ];
        foreach ($patterns as $regex => $reason) {
            if (preg_match($regex, $message) === 1) {
                throw new ApiException('validation_failed', $reason, 422, ['fields' => ['message' => [$reason]]]);
            }
        }
    }

    /** @return array<string, mixed> */
    private function reply(GbpReply $r): array
    {
        return ['id' => $r->id, 'text' => $r->text, 'status' => $r->status, 'checks' => $r->checks, 'ai_generated' => $r->ai_generation_id !== null,
            'created_by' => $this->name($r->created_by), 'approved_by' => $this->name($r->approved_by), 'approved_at' => $r->approved_at?->toIso8601String(),
            'consent_by' => $this->name($r->consent_by), 'submitted_at' => $r->submitted_at?->toIso8601String(), 'moderation_state' => $r->moderation_state, 'policy_reason' => $r->policy_reason];
    }

    private function connection(WorkspaceContext $ctx): ?GbpConnection
    {
        return GbpConnection::query()->where('workspace_id', $ctx->workspace->id)->first();
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function find(string $class, string $id, WorkspaceContext $ctx): Model
    {
        return $class::query()->where('workspace_id', $ctx->workspace->id)->whereKey($id)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
    }

    private function name(?string $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        return $this->names[$userId] ??= User::query()->find($userId)?->name;
    }
}
