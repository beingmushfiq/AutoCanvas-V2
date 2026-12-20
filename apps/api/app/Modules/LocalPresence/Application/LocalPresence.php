<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Automation\Application\AutomationEvents;
use App\Modules\Brands\Domain\Brand;
use App\Modules\LocalPresence\Domain\GbpChangeRequest;
use App\Modules\LocalPresence\Domain\GbpConnection;
use App\Modules\LocalPresence\Domain\GbpEvent;
use App\Modules\LocalPresence\Domain\GbpLocation;
use App\Modules\LocalPresence\Domain\GbpReply;
use App\Modules\LocalPresence\Domain\GbpReview;
use App\Modules\LocalPresence\Notifications\ReviewsNotification;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Connections, location discovery and sync, profile change requests and retention
 * (LOCAL_PRESENCE_AND_REPUTATION.md §2–§3, §6). Provider content is stored with its retrieval time
 * and a 30-day expiry and refreshed on every sync.
 */
final class LocalPresence
{
    /** Profile fields that can be changed through a request, with their length limits. */
    public const EDITABLE = ['description' => 750, 'phone' => 40, 'website' => 300, 'hours' => 300, 'open_status' => 30];

    public function __construct(private readonly PolicyGate $gate, private readonly AuditLog $audit) {}

    public function connect(WorkspaceContext $ctx, string $provider, string $attestation): GbpConnection
    {
        $p = $this->gate->provider($provider);
        if (GbpConnection::query()->where('workspace_id', $ctx->workspace->id)->exists()) {
            throw new ApiException('gbp.already_connected', 'A Business Profile account is already connected. Disconnect it first.', 409);
        }
        $connection = new GbpConnection(['workspace_id' => $ctx->workspace->id, 'provider' => $provider, 'attestation' => $attestation, 'attested_by' => $ctx->user->id, 'attested_at' => now()]);
        $account = $p->account($connection);
        $connection->fill(['account_id' => $account['id'], 'account_name' => $account['name']])->save();
        $this->audit->record('gbp.connected', $ctx->workspace, $connection, ['provider' => $provider], $ctx->user);
        $this->sync($connection);

        return $connection;
    }

    /** Disassociation: all provider content and local work for the account is deleted at once. */
    public function disconnect(WorkspaceContext $ctx, GbpConnection $connection): void
    {
        $this->audit->record('gbp.disconnected', $ctx->workspace, $connection, ['provider' => $connection->provider, 'account' => $connection->account_id], $ctx->user);
        $connection->delete();
    }

    /**
     * Discovers locations, refreshes profiles, and reads reviews and reply moderation for managed,
     * verified locations.
     *
     * @return array{locations: int, reviews: int, new_reviews: int}
     */
    public function sync(GbpConnection $connection): array
    {
        $p = $this->gate->provider($connection);
        $expires = now()->addDays((int) config('gbp.retention_days'));
        $counts = ['locations' => 0, 'reviews' => 0, 'new_reviews' => 0];
        foreach ($p->locations($connection) as $l) {
            $location = GbpLocation::query()->firstOrNew(['connection_id' => $connection->id, 'provider_location_id' => $l['id']], ['workspace_id' => $connection->workspace_id]);
            $location->fill(['title' => mb_substr($l['title'], 0, 200), 'verified' => $l['verified'], 'profile' => $l['profile'], 'retrieved_at' => now(), 'retention_expires_at' => $expires])->save();
            $counts['locations']++;
            // Reviews only for verified locations someone chose to manage.
            if (! $location->managed || ! $location->verified) {
                continue;
            }
            $seen = [];
            foreach ($p->reviews($connection, $l['id']) as $r) {
                $seen[] = $r['id'];
                $review = GbpReview::query()->firstOrNew(['location_id' => $location->id, 'provider_review_id' => $r['id']], ['workspace_id' => $connection->workspace_id]);
                $isNew = ! $review->exists;
                $review->fill([
                    'reviewer_name' => $r['reviewer'], 'rating' => max(1, min(5, $r['rating'])), 'comment' => $r['comment'], 'reviewed_at' => $r['created_at'],
                    'provider_reply' => $r['reply'], 'retrieved_at' => now(), 'retention_expires_at' => $expires,
                ]);
                if ($isNew && $review->sla_due_at === null) {
                    $slaHours = max(1, (int) ($location->reply_sla_hours ?: 24));
                    $review->sla_due_at = $review->reviewed_at->copy()->addHours($slaHours);
                }
                $review->save();
                $this->reconcile($location, $review);
                $counts['reviews']++;
                if ($isNew) {
                    $counts['new_reviews']++;
                    $this->event($location, $r['id'], 'review_received', "A {$review->rating}-star review arrived.", null);
                    app(AutomationEvents::class)->emit('gbp.review_received', $connection->workspace_id, "gbp.review:{$review->id}", [
                        'location_id' => $location->id,
                        'review_id' => $review->id,
                        'brand_id' => $location->brand_id,
                        'title' => "{$review->rating}-star review on {$location->title}",
                        'text' => mb_substr((string) ($review->comment ?? ''), 0, 500),
                        'service' => 'gbp_location',
                    ]);
                }
            }
            // Reviews removed on the provider are removed here too.
            GbpReview::query()->where('location_id', $location->id)->whereNotIn('provider_review_id', $seen)->delete();
        }
        $connection->forceFill(['last_synced_at' => now()])->save();
        if ($counts['new_reviews'] > 0) {
            ReviewsNotification::members($connection->workspace_id, 'review.reply', $counts['new_reviews'] === 1 ? 'A new customer review arrived.' : "{$counts['new_reviews']} new customer reviews arrived.");
        }

        return $counts;
    }

    /** Records the provider's moderation decision on the reply we sent. */
    private function reconcile(GbpLocation $location, GbpReview $review): void
    {
        $reply = GbpReply::query()->where('location_id', $location->id)->where('provider_review_id', $review->provider_review_id)->where('status', 'submitted')->latest('submitted_at')->first();
        $state = $review->provider_reply['state'] ?? null;
        if ($reply === null || $state === null || $reply->moderation_state === $state || ($review->provider_reply['comment'] ?? null) !== $reply->text) {
            return;
        }
        $reply->forceFill(['moderation_state' => $state, 'policy_reason' => $review->provider_reply['policy_reason'] ?? null])->save();
        $this->event($location, $review->provider_review_id, 'moderation_updated', "The reply was {$this->stateLabel($state)} by the provider.", null);
        if ($state === 'REJECTED' && $reply->consent_by !== null) {
            WorkspaceMembership::query()->with('user')->where('workspace_id', $location->workspace_id)->where('user_id', $reply->consent_by)->where('status', MembershipStatus::Active)->first()
                ?->user->notify(new ReviewsNotification($location->workspace_id, 'Your reply was rejected: '.($reply->policy_reason ?? 'no reason given.'), $review->id));
        }
    }

    /** @param array<string, mixed> $data */
    public function updateLocation(WorkspaceContext $ctx, GbpLocation $location, array $data): GbpLocation
    {
        if (array_key_exists('brand_id', $data) && $data['brand_id'] !== null && ! Brand::query()->where('workspace_id', $ctx->workspace->id)->whereKey($data['brand_id'])->exists()) {
            throw new ApiException('validation_failed', 'Choose a brand from this workspace.', 422, ['fields' => ['brand_id' => ['Choose a brand from this workspace.']]]);
        }
        if (array_key_exists('manager_id', $data) && $data['manager_id'] !== null
            && ! WorkspaceMembership::query()->where('workspace_id', $ctx->workspace->id)->where('user_id', $data['manager_id'])->where('status', MembershipStatus::Active)->exists()) {
            throw new ApiException('validation_failed', 'Choose a member of this workspace.', 422, ['fields' => ['manager_id' => ['Choose a member of this workspace.']]]);
        }
        $wasManaged = $location->managed;
        $location->fill(array_intersect_key($data, array_flip(['managed', 'brand_id', 'group_name', 'manager_id', 'reply_sla_hours'])))->save();
        $this->audit->record('gbp.location_updated', $ctx->workspace, $location, ['fields' => array_keys($data)], $ctx->user);
        if (! $wasManaged && $location->managed) {
            $this->sync(GbpConnection::query()->findOrFail($location->connection_id));
        }
        if ($wasManaged && ! $location->managed) {
            // Stop holding review content for locations nobody manages.
            GbpReview::query()->where('location_id', $location->id)->delete();
        }

        return $location->refresh();
    }

    // --- Profile change requests ---

    /** @param array<string, mixed> $changes */
    public function draftChange(WorkspaceContext $ctx, GbpLocation $location, array $changes, ?string $note): GbpChangeRequest
    {
        $connection = GbpConnection::query()->findOrFail($location->connection_id);
        $this->gate->require($connection, 'gbp.locations.update');
        if (! $location->verified) {
            throw new ApiException('gbp.unverified', 'Only verified locations can be changed. Verify it in Google Business Profile first.', 409);
        }
        $clean = [];
        $errors = [];
        foreach ($changes as $key => $value) {
            if (! array_key_exists($key, self::EDITABLE)) {
                $errors["changes.{$key}"] = ['This field can\'t be changed here. Use Google Business Profile.'];

                continue;
            }
            $value = trim((string) (is_scalar($value) ? $value : ''));
            if (mb_strlen($value) > self::EDITABLE[$key]) {
                $errors["changes.{$key}"] = ['Keep this under '.self::EDITABLE[$key].' characters.'];
            }
            if ($key === 'website' && $value !== '' && (filter_var($value, FILTER_VALIDATE_URL) === false || ! str_starts_with(strtolower($value), 'http'))) {
                $errors['changes.website'] = ['Use a full address starting with https://.'];
            }
            if ($key === 'open_status' && ! in_array($value, ['OPEN', 'CLOSED_TEMPORARILY'], true)) {
                $errors['changes.open_status'] = ['Choose open or temporarily closed.'];
            }
            if (($location->profile[$key] ?? null) !== $value) {
                $clean[$key] = $value;
            }
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'Some changes need fixing.', 422, ['fields' => $errors]);
        }
        if ($clean === []) {
            throw new ApiException('validation_failed', 'Nothing has changed.', 422, ['fields' => ['changes' => ['Change at least one field.']]]);
        }
        $request = GbpChangeRequest::query()->create(['workspace_id' => $ctx->workspace->id, 'location_id' => $location->id, 'changes' => $clean, 'note' => $note, 'created_by' => $ctx->user->id]);
        $this->audit->record('gbp.change_drafted', $ctx->workspace, $request, ['fields' => array_keys($clean)], $ctx->user);

        return $request;
    }

    /** Sends a change with the person's explicit consent, then re-reads the profile to confirm. */
    public function submitChange(WorkspaceContext $ctx, GbpChangeRequest $request): GbpChangeRequest
    {
        if ($request->status !== 'draft') {
            throw new ApiException('gbp.not_draft', 'This change was already sent.', 409);
        }
        $location = GbpLocation::query()->findOrFail($request->location_id);
        $connection = GbpConnection::query()->findOrFail($location->connection_id);
        $this->gate->require($connection, 'gbp.locations.update');
        $request->forceFill(['status' => 'submitted', 'consent_by' => $ctx->user->id, 'consent_at' => now()])->save();
        try {
            $this->gate->provider($connection)->updateProfile($connection, $location->provider_location_id, $request->changes);
        } catch (ApiException $e) {
            $request->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 255)])->save();
            throw $e;
        }
        $this->sync($connection);
        $profile = (array) $location->refresh()->profile;
        $applied = array_filter($request->changes, fn (string $v, string $k): bool => ($profile[$k] ?? null) === $v, ARRAY_FILTER_USE_BOTH) === $request->changes;
        $request->forceFill($applied ? ['status' => 'applied', 'applied_at' => now()] : ['status' => 'failed', 'error' => 'The provider didn\'t show the change after it was sent.'])->save();
        $this->audit->record('gbp.change_submitted', $ctx->workspace, $request, ['applied' => $applied, 'consent' => true], $ctx->user);

        return $request;
    }

    /**
     * Completeness and freshness for one location. Never a ranking promise.
     *
     * @return list<array{key: string, ok: bool, message: string}>
     */
    public static function health(GbpLocation $location): array
    {
        $p = (array) $location->profile;
        $fresh = $location->retrieved_at !== null && $location->retrieved_at->gt(now()->subHours((int) config('gbp.fresh_hours')));
        $pending = GbpChangeRequest::query()->where('location_id', $location->id)->whereIn('status', ['draft', 'submitted'])->count();
        $unanswered = GbpReview::query()->where('location_id', $location->id)->whereNull('provider_reply')->count();
        $item = fn (string $key, bool $ok, string $message): array => ['key' => $key, 'ok' => $ok, 'message' => $message];

        return [
            $item('verified', $location->verified, $location->verified ? 'Verified by Google.' : 'Not verified: reviews and edits aren\'t available until it is.'),
            $item('description', ($p['description'] ?? '') !== '', ($p['description'] ?? '') !== '' ? 'Has a description.' : 'Add a description.'),
            $item('phone', ($p['phone'] ?? '') !== '', ($p['phone'] ?? '') !== '' ? 'Has a phone number.' : 'Add a phone number.'),
            $item('website', ($p['website'] ?? '') !== '', ($p['website'] ?? '') !== '' ? 'Has a website.' : 'Add a website.'),
            $item('hours', ($p['hours'] ?? '') !== '', ($p['hours'] ?? '') !== '' ? 'Has opening hours.' : 'Add opening hours.'),
            $item('fresh', $fresh, $fresh ? 'Synced recently.' : 'Not synced for a week: sync to refresh.'),
            $item('pending', $pending === 0, $pending === 0 ? 'No changes waiting.' : "{$pending} change(s) waiting to be sent or confirmed."),
            $item('replies', $unanswered === 0, $unanswered === 0 ? 'Every review has a reply.' : "{$unanswered} review(s) without a reply."),
        ];
    }

    /**
     * Deletes provider content past its retention expiry (D-160): reviews go; location profiles are
     * blanked until the next sync.
     *
     * @return array{reviews: int, profiles: int}
     */
    public static function purgeExpired(): array
    {
        return DB::transaction(fn (): array => [
            'reviews' => GbpReview::query()->where('retention_expires_at', '<=', now())->delete(),
            'profiles' => GbpLocation::query()->where('retention_expires_at', '<=', now())->whereNotNull('profile')->update(['profile' => null, 'retrieved_at' => null]),
        ]);
    }

    public function event(GbpLocation $location, ?string $reviewId, string $type, string $message, ?string $actorId): void
    {
        GbpEvent::query()->create(['workspace_id' => $location->workspace_id, 'location_id' => $location->id, 'provider_review_id' => $reviewId, 'type' => $type, 'message' => mb_substr($message, 0, 255), 'actor_id' => $actorId]);
    }

    private function stateLabel(string $state): string
    {
        return ['APPROVED' => 'approved', 'REJECTED' => 'rejected', 'PENDING' => 'held for review'][$state] ?? strtolower($state);
    }
}
