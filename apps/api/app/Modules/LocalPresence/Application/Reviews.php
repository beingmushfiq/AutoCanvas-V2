<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Application;

use App\Modules\Ai\Domain\AiGenerationJob;
use App\Modules\Audit\Application\AuditLog;
use App\Modules\LocalPresence\Domain\GbpConnection;
use App\Modules\LocalPresence\Domain\GbpLocation;
use App\Modules\LocalPresence\Domain\GbpReply;
use App\Modules\LocalPresence\Domain\GbpReview;
use App\Modules\LocalPresence\Notifications\ReviewsNotification;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Carbon;

/**
 * Review replies (LOCAL_PRESENCE_AND_REPUTATION.md §4): draft → policy check → approval →
 * explicit send consent → provider update → re-read moderation state. A draft, AI-written or not,
 * is never public until someone with review.reply sends it. Nothing here can run from automations.
 */
final class Reviews
{
    public function __construct(private readonly PolicyGate $gate, private readonly LocalPresence $presence, private readonly AuditLog $audit) {}

    public function draft(WorkspaceContext $ctx, GbpReview $review, string $text, ?string $generationId): GbpReply
    {
        $location = GbpLocation::query()->findOrFail($review->location_id);
        $this->gate->require($this->connection($location), 'gbp.reviews.reply');
        if ($generationId !== null && ! AiGenerationJob::query()->where('workspace_id', $ctx->workspace->id)->whereKey($generationId)->exists()) {
            throw new ApiException('validation_failed', 'Unknown AI generation.', 422, ['fields' => ['ai_generation_id' => ['Unknown AI generation.']]]);
        }
        // One working draft per review: editing replaces it and clears any approval.
        $reply = GbpReply::query()->where('location_id', $location->id)->where('provider_review_id', $review->provider_review_id)->whereIn('status', ['draft', 'approved'])->first()
            ?? new GbpReply(['workspace_id' => $ctx->workspace->id, 'location_id' => $location->id, 'review_id' => $review->id, 'provider_review_id' => $review->provider_review_id, 'created_by' => $ctx->user->id]);
        $reply->fill(['text' => $text, 'checks' => ReplyPolicy::check($text), 'status' => 'draft', 'approved_by' => null, 'approved_at' => null, 'ai_generation_id' => $generationId ?? $reply->ai_generation_id])->save();
        $this->presence->event($location, $review->provider_review_id, 'reply_drafted', $generationId !== null ? 'A reply was drafted with AI.' : 'A reply was drafted.', $ctx->user->id);
        if (! $ctx->can('review.reply')) {
            ReviewsNotification::members($ctx->workspace->id, 'review.reply', 'A review reply is waiting for approval.', $review->id, $ctx->user->id);
        }

        return $reply;
    }

    public function approve(WorkspaceContext $ctx, GbpReply $reply): GbpReply
    {
        if ($reply->status !== 'draft') {
            throw new ApiException('gbp.not_draft', 'Only a draft can be approved.', 409);
        }
        $reply->checks = ReplyPolicy::check($reply->text);
        if (ReplyPolicy::blocked($reply->checks)) {
            $reply->save();
            throw new ApiException('gbp.reply_blocked', 'Fix the problems with this reply first.', 422, ['checks' => $reply->checks]);
        }
        $reply->forceFill(['status' => 'approved', 'approved_by' => $ctx->user->id, 'approved_at' => now()])->save();
        $this->presence->event(GbpLocation::query()->findOrFail($reply->location_id), $reply->provider_review_id, 'reply_approved', 'The reply was approved.', $ctx->user->id);

        return $reply;
    }

    /** Sends an approved reply. The caller must have confirmed this specific send (consent). */
    public function send(WorkspaceContext $ctx, GbpReply $reply): GbpReply
    {
        if ($reply->status !== 'approved') {
            throw new ApiException('gbp.not_approved', 'Approve the reply before sending it.', 409);
        }
        $location = GbpLocation::query()->findOrFail($reply->location_id);
        $connection = $this->connection($location);
        $this->gate->require($connection, 'gbp.reviews.reply');
        if (! $location->verified) {
            throw new ApiException('gbp.unverified', 'Replies are only possible for verified locations.', 409);
        }
        $state = $this->gate->provider($connection)->putReply($connection, $location->provider_location_id, $reply->provider_review_id, $reply->text);
        // Earlier sent replies to this review are replaced.
        GbpReply::query()->where('location_id', $location->id)->where('provider_review_id', $reply->provider_review_id)->where('status', 'submitted')->update(['status' => 'superseded']);
        $reply->forceFill(['status' => 'submitted', 'consent_by' => $ctx->user->id, 'consent_at' => now(), 'submitted_at' => now(), 'moderation_state' => $state])->save();
        $this->presence->event($location, $reply->provider_review_id, 'reply_submitted', 'The reply was sent to the provider and is awaiting moderation.', $ctx->user->id);
        $this->audit->record('gbp.reply_sent', $ctx->workspace, $reply, ['consent' => true, 'state' => $state], $ctx->user);
        // Re-read to pick up the provider's moderation result.
        $this->presence->sync($connection);

        return $reply->refresh();
    }

    public function deleteReply(WorkspaceContext $ctx, GbpReview $review): void
    {
        $location = GbpLocation::query()->findOrFail($review->location_id);
        $connection = $this->connection($location);
        $this->gate->require($connection, 'gbp.reviews.reply.delete');
        if ($review->provider_reply === null) {
            throw new ApiException('gbp.no_reply', 'This review has no reply.', 409);
        }
        $this->gate->provider($connection)->deleteReply($connection, $location->provider_location_id, $review->provider_review_id);
        GbpReply::query()->where('location_id', $location->id)->where('provider_review_id', $review->provider_review_id)->where('status', 'submitted')->update(['status' => 'superseded']);
        $this->presence->event($location, $review->provider_review_id, 'reply_deleted', 'The public reply was deleted.', $ctx->user->id);
        $this->audit->record('gbp.reply_deleted', $ctx->workspace, $review, [], $ctx->user);
        $this->presence->sync($connection);
    }

    /**
     * Ratings, counts and reply coverage from the reviews AutoCanvas currently holds for verified,
     * managed locations; nothing is shown for locations without data.
     *
     * @param  list<string>  $locationIds
     * @return array{count: int, average: float|null, by_rating: array<int, int>, replied: int, reply_rate: float|null, median_reply_hours: float|null, overdue_count: int, themes: array<string, int>}
     */
    public static function summary(array $locationIds): array
    {
        $reviews = GbpReview::query()->whereIn('location_id', $locationIds)->get();
        $count = $reviews->count();
        $hours = [];
        $overdue = 0;
        $themes = [];
        foreach ($reviews as $r) {
            if ($r->provider_reply !== null) {
                $hours[] = max(0.0, $r->reviewed_at->diffInMinutes(Carbon::parse($r->provider_reply['updated_at'])) / 60);
            } elseif ($r->sla_due_at !== null && $r->sla_due_at->isPast()) {
                $overdue++;
            }
            foreach ($r->themes ?? [] as $tag) {
                $themes[$tag] = ($themes[$tag] ?? 0) + 1;
            }
        }
        arsort($themes);
        sort($hours);
        $mid = intdiv(count($hours), 2);
        $median = $hours === [] ? null : (count($hours) % 2 === 1 ? $hours[$mid] : ($hours[$mid - 1] + $hours[$mid]) / 2);
        $replied = $reviews->filter(fn (GbpReview $r): bool => $r->provider_reply !== null)->count();
        $byRating = [];
        foreach ([5, 4, 3, 2, 1] as $n) {
            $byRating[$n] = $reviews->where('rating', $n)->count();
        }

        return [
            'count' => $count,
            'average' => $count > 0 ? round((float) $reviews->avg('rating'), 2) : null,
            'by_rating' => $byRating,
            'replied' => $replied,
            'reply_rate' => $count > 0 ? round($replied / $count, 3) : null,
            'median_reply_hours' => $median === null ? null : round($median, 1),
            'overdue_count' => $overdue,
            'themes' => array_slice($themes, 0, 12, true),
        ];
    }

    private function connection(GbpLocation $location): GbpConnection
    {
        return GbpConnection::query()->findOrFail($location->connection_id);
    }
}
