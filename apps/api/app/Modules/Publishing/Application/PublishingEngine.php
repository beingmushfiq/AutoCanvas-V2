<?php

declare(strict_types=1);

namespace App\Modules\Publishing\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Automation\Application\AutomationEvents;
use App\Modules\Content\Application\ContentService;
use App\Modules\Content\Application\ContentValidator;
use App\Modules\Content\Notifications\ContentReviewNotification;
use App\Modules\Identity\Domain\User;
use App\Modules\Publishing\Domain\PublishingAttempt;
use App\Modules\Publishing\Domain\PublishingDestination as D;
use App\Modules\SocialConnections\Application\CapabilityGuard;
use App\Modules\SocialConnections\Application\CredentialManager;
use App\Modules\SocialConnections\Connectors\ConnectorException;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\PublishingConnector;
use App\Modules\SocialConnections\Connectors\PublishRequest;
use App\Modules\SocialConnections\Connectors\PublishResult;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Publishes one destination (INTEGRATIONS.md §8, ARCHITECTURE.md §11):
 * claim atomically -> re-check approval, account, capability and content -> one attempt with a
 * stable idempotency key -> record the outcome. An unclear outcome is never retried blindly: it
 * is reconciled with the provider first.
 */
final class PublishingEngine
{
    public function __construct(
        private readonly ConnectorRegistry $registry,
        private readonly CredentialManager $credentials,
        private readonly CapabilityGuard $capabilities,
        private readonly ContentValidator $validator,
        private readonly ContentService $content,
        private readonly MediaPublishPreparer $media,
        private readonly ContentStatusAggregator $aggregator,
        private readonly AuditLog $audit,
    ) {}

    public function publish(string $destinationId): void
    {
        if (! $this->claim($destinationId)) {
            return; // not due, already taken by another worker, or no longer scheduled
        }
        $destination = D::query()->with(['item', 'version', 'account.connection'])->findOrFail($destinationId);

        $blocked = $this->preflight($destination);
        if ($blocked !== null) {
            [$status, $code, $message] = $blocked;
            $this->finish($destination, $status, $code, $message);

            return;
        }

        $attempt = PublishingAttempt::query()->create([
            'destination_id' => $destination->id,
            'attempt_number' => $destination->attempt_count + 1,
            'started_at' => now(),
        ]);
        $destination->increment('attempt_count');

        try {
            $connector = $this->publishingConnector($destination->account->provider_key);
            $result = $connector->publish($this->credentials->accessToken($destination->account->connection), new PublishRequest(
                $destination->account->provider_account_id,
                $destination->version->textFor($destination->social_account_id),
                $this->media->prepare($destination->version->body['media_asset_ids']),
                $destination->idempotency_key,
            ));
            $this->recordAttempt($attempt, $result->status);
            $this->applyResult($destination, $result);
        } catch (ConnectorException $e) {
            $this->handleFailure($destination, $attempt, $e);
        } catch (ApiException $e) {
            // CredentialManager: the grant is gone.
            $this->recordAttempt($attempt, 'failed', $e->errorCode, $e->getMessage());
            $this->finish($destination, D::NEEDS_REAUTH, $e->errorCode, $e->getMessage());
        } catch (Throwable $e) {
            // We may have sent the request: treat as unknown and reconcile before anything else.
            Log::error('Publishing failed unexpectedly', ['destination_id' => $destination->id, 'exception' => $e::class]);
            $this->recordAttempt($attempt, 'unknown', 'internal_error', 'Unexpected error while publishing.');
            $this->toUnknown($destination, 'internal_error', 'The result is unclear. AutoCanvas will check with the network.');
        }
    }

    /** Asks the provider what happened, by idempotency key. Safe to run any number of times. */
    public function reconcile(string $destinationId): void
    {
        $destination = D::query()->with(['item', 'account.connection'])->findOrFail($destinationId);
        if (! in_array($destination->status, [D::PROVIDER_PROCESSING, D::UNKNOWN_OUTCOME], true)) {
            return;
        }
        try {
            $connector = $this->publishingConnector($destination->account->provider_key);
            $result = $connector->reconcile($this->credentials->accessToken($destination->account->connection), $destination->account->provider_account_id, $destination->idempotency_key);
        } catch (Throwable) {
            $this->scheduleCheck($destination);

            return;
        }

        if ($result !== null) {
            $this->applyResult($destination, $result);
        } elseif ($destination->status === D::UNKNOWN_OUTCOME) {
            // Confirmed absent: retrying now cannot create a duplicate.
            $this->requeue($destination, now(), 'not_found_after_unclear_result');
        } else {
            $this->finish($destination, D::FAILED, 'lost_by_provider', 'The network accepted the post but no longer has it.');
        }
    }

    private function claim(string $destinationId): bool
    {
        return D::query()->whereKey($destinationId)
            ->where('status', D::SCHEDULED)
            ->where('scheduled_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->update(['status' => D::PUBLISHING, 'locked_until' => now()->addMinutes((int) config('publishing.claim_minutes'))]) === 1;
    }

    /** @return array{string, string, string}|null [status, code, message] when publishing must not happen */
    private function preflight(D $destination): ?array
    {
        $item = $destination->item;
        if ($item->trashed() || $item->current_version_id !== $destination->content_version_id) {
            return [D::CANCELLED, 'cancelled.superseded', 'The content changed after it was scheduled.'];
        }
        if (! $this->content->isApproved($destination->version)) {
            return [D::CANCELLED, 'cancelled.not_approved', 'This version is no longer approved.'];
        }
        $connector = $this->registry->available()[$destination->account->provider_key] ?? null;
        if (! $connector instanceof PublishingConnector || (! $connector->isTest() && ! config('publishing.real_providers_enabled'))) {
            return [D::FAILED, 'provider_disabled', 'Publishing to this network isn\'t enabled.'];
        }
        $media = count($destination->version->body['media_asset_ids']);
        try {
            $this->capabilities->ensure($destination->account, $media === 0 ? 'content.publish.text' : ($media === 1 ? 'content.publish.image' : 'content.publish.carousel'));
        } catch (ApiException $e) {
            $reauth = $destination->account->connection->status !== 'active';

            return [$reauth ? D::NEEDS_REAUTH : D::FAILED, 'capability', $e->getMessage()];
        }
        $validation = $this->validator->validate($item, $destination->version);
        $issues = array_merge($validation['general'], $validation['destinations'][$destination->social_account_id] ?? []);
        foreach ($issues as $issue) {
            if ($issue['severity'] === 'error') {
                return [D::FAILED, $issue['code'], $issue['message']];
            }
        }

        return null;
    }

    private function applyResult(D $destination, PublishResult $result): void
    {
        if ($result->status === PublishResult::PUBLISHED) {
            $destination->forceFill([
                'status' => D::PUBLISHED, 'provider_post_id' => $result->providerPostId, 'provider_url' => $result->url,
                'published_at' => now(), 'locked_until' => null, 'last_error_code' => null, 'last_error' => null,
            ])->save();
            $this->audit->record('publishing.published', $this->workspace($destination), $destination, [
                'account' => $destination->account->display_name, 'provider_post_id' => $result->providerPostId,
            ]);
            $this->aggregator->refresh($destination->item);
            $this->emit('post.published', $destination);

            return;
        }
        $destination->forceFill(['status' => D::PROVIDER_PROCESSING, 'provider_post_id' => $result->providerPostId, 'provider_url' => $result->url])->save();
        $this->scheduleCheck($destination);
    }

    private function handleFailure(D $destination, PublishingAttempt $attempt, ConnectorException $e): void
    {
        if ($e->unknownOutcome) {
            $this->recordAttempt($attempt, 'unknown', $e->errorCode, $e->getMessage());
            $this->toUnknown($destination, $e->errorCode, 'The network didn\'t confirm the result. AutoCanvas will check before trying again.');
        } elseif ($e->needsReauthorization) {
            $this->recordAttempt($attempt, 'failed', $e->errorCode, $e->getMessage());
            $this->credentials->markNeedsReauthorization($destination->account->connection, $e->errorCode);
            $this->finish($destination, D::NEEDS_REAUTH, $e->errorCode, 'Reconnect this account to publish.');
        } elseif ($e->retryable && $destination->attempt_count < (int) config('publishing.max_attempts')) {
            $this->recordAttempt($attempt, 'retry', $e->errorCode, $e->getMessage());
            $delay = max($e->retryAfterSeconds ?? 0, 30 * (2 ** ($destination->attempt_count - 1)));
            $this->requeue($destination, now()->addSeconds($delay), $e->errorCode, $e->getMessage());
        } else {
            $this->recordAttempt($attempt, 'failed', $e->errorCode, $e->getMessage());
            $this->finish($destination, D::FAILED, $e->errorCode, $e->getMessage());
        }
    }

    private function toUnknown(D $destination, string $code, string $message): void
    {
        $destination->forceFill(['status' => D::UNKNOWN_OUTCOME, 'last_error_code' => $code, 'last_error' => $message])->save();
        $this->scheduleCheck($destination);
        $this->aggregator->refresh($destination->item);
    }

    private function scheduleCheck(D $destination): void
    {
        if ($destination->check_count >= (int) config('publishing.max_status_checks')) {
            $this->finish($destination, D::FAILED, 'unresolved', 'The network never confirmed the result. Check the account before retrying.');

            return;
        }
        $delay = min(600, 15 * (2 ** min($destination->check_count, 5)));
        $destination->forceFill(['check_count' => $destination->check_count + 1, 'next_check_at' => now()->addSeconds($delay)])->save();
        $this->aggregator->refresh($destination->item);
    }

    private function requeue(D $destination, \DateTimeInterface $at, string $code, ?string $message = null): void
    {
        $destination->forceFill([
            'status' => D::SCHEDULED, 'next_attempt_at' => $at, 'locked_until' => null,
            'last_error_code' => $code, 'last_error' => $message,
        ])->save();
        $this->aggregator->refresh($destination->item);
    }

    private function finish(D $destination, string $status, string $code, string $message): void
    {
        DB::transaction(function () use ($destination, $status, $code, $message): void {
            $destination->forceFill(['status' => $status, 'locked_until' => null, 'last_error_code' => $code, 'last_error' => mb_substr($message, 0, 300)])->save();
            $this->aggregator->refresh($destination->item);
        });
        if ($status !== D::CANCELLED) {
            $this->audit->record('publishing.failed', $this->workspace($destination), $destination, ['code' => $code, 'account' => $destination->account->display_name]);
            $creator = $destination->item->created_by ? User::query()->find($destination->item->created_by) : null;
            $creator?->notify(new ContentReviewNotification('publishing.failed', $destination->item, $destination->account->display_name));
            $this->emit('post.failed', $destination);
        }
    }

    private function emit(string $type, D $destination): void
    {
        app(AutomationEvents::class)->emit($type, $destination->workspace_id, "{$type}:{$destination->id}", [
            'destination_id' => $destination->id, 'content_id' => $destination->content_item_id, 'account_id' => $destination->social_account_id,
            'brand_id' => $destination->item->brand_id, 'title' => $destination->item->title, 'url' => $destination->provider_url,
        ]);
    }

    private function recordAttempt(PublishingAttempt $attempt, string $outcome, ?string $code = null, ?string $summary = null): void
    {
        $attempt->forceFill(['outcome' => $outcome, 'error_code' => $code, 'error_summary' => $summary ? mb_substr($summary, 0, 300) : null, 'finished_at' => now()])->save();
    }

    private function publishingConnector(string $key): PublishingConnector
    {
        $connector = $this->registry->get($key);
        if (! $connector instanceof PublishingConnector) {
            throw new ConnectorException('unsupported', 'This network does not support publishing.');
        }

        return $connector;
    }

    private function workspace(D $destination): ?Workspace
    {
        return Workspace::query()->find($destination->workspace_id);
    }
}
