<?php

declare(strict_types=1);

namespace App\Modules\Publishing\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Content\Application\ContentService;
use App\Modules\Content\Application\ContentValidator;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentStatus;
use App\Modules\Publishing\Domain\PublishingDestination as D;
use App\Modules\Publishing\Jobs\PublishDestination;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/** Scheduling, cancelling and recovery commands for publishing. */
final class PublishingService
{
    public function __construct(
        private readonly ContentService $content,
        private readonly ContentValidator $validator,
        private readonly ContentStatusAggregator $aggregator,
        private readonly PublishingEngine $engine,
        private readonly AuditLog $audit,
        private readonly Entitlements $entitlements,
    ) {}

    /** @param array{version_id: string, publish_now?: bool, scheduled_local?: string|null, timezone?: string|null} $data */
    public function schedule(WorkspaceContext $ctx, ContentItem $item, array $data): ContentItem
    {
        $now = ($data['publish_now'] ?? false) === true;
        [$at, $tz] = $now ? [CarbonImmutable::now(), $ctx->workspace->timezone] : $this->parseLocal($data);

        $destinationIds = DB::transaction(function () use ($ctx, $item, $data, $at, $tz): array {
            $item = ContentItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($item->current_version_id !== $data['version_id']) {
                throw new ApiException('content.version_conflict', 'This content changed since you opened it. Reload to see the latest version.', 409);
            }
            if (! in_array($item->status, [ContentStatus::APPROVED, ContentStatus::SCHEDULED], true)) {
                throw new ApiException('content.not_approved', 'Only approved content can be scheduled.', 409);
            }
            $version = $item->currentVersion()->firstOrFail();
            if (! $this->content->isApproved($version)) {
                throw new ApiException('content.not_approved', 'Only approved content can be scheduled.', 409);
            }
            $result = $this->validator->validate($item, $version, $at);
            if (ContentValidator::hasErrors($result)) {
                throw new ApiException('content.invalid', 'Fix the problems shown for each account first.', 422, $result);
            }

            // Each account a post goes to counts once toward the month it's scheduled in; rescheduling
            // replaces this post's own pending destinations, so those don't count twice.
            $own = $item->destinations()->where('status', D::SCHEDULED)->whereBetween('scheduled_at', [$at->startOfMonth(), $at->endOfMonth()])->count();
            $this->entitlements->ensure($ctx->workspace, 'posts_per_month', count($version->accountIds()), $at, $own);

            // Rescheduling replaces anything not yet started.
            $item->destinations()->where('status', D::SCHEDULED)->update(['status' => D::CANCELLED, 'last_error_code' => 'cancelled.rescheduled']);
            $ids = [];
            foreach ($version->accountIds() as $accountId) {
                $ids[] = D::query()->create([
                    'workspace_id' => $item->workspace_id,
                    'content_item_id' => $item->id,
                    'content_version_id' => $version->id,
                    'social_account_id' => $accountId,
                    'status' => D::SCHEDULED,
                    'scheduled_at' => $at,
                    'timezone' => $tz,
                    'idempotency_key' => (string) Str::uuid7(),
                ])->id;
            }
            $item->update(['status' => ContentStatus::SCHEDULED]);
            $this->audit->record('publishing.scheduled', $ctx->workspace, $item, [
                'version' => $version->version_number, 'scheduled_at' => $at->toIso8601String(), 'timezone' => $tz, 'destinations' => count($ids),
            ]);

            return $ids;
        });

        if ($now) {
            // Rows are committed; nudge the queue instead of waiting for the next relay tick.
            foreach ($destinationIds as $id) {
                PublishDestination::dispatch($id);
            }
        }

        return $item->refresh();
    }

    public function cancel(WorkspaceContext $ctx, ContentItem $item): ContentItem
    {
        DB::transaction(function () use ($ctx, $item): void {
            $count = $item->destinations()->where('status', D::SCHEDULED)->update(['status' => D::CANCELLED, 'last_error_code' => 'cancelled.by_user']);
            $this->aggregator->refresh($item->refresh());
            $this->audit->record('publishing.cancelled', $ctx->workspace, $item, ['destinations' => $count]);
        });

        return $item->refresh();
    }

    public function retry(WorkspaceContext $ctx, ContentItem $item, D $destination): ContentItem
    {
        if ($destination->status === D::UNKNOWN_OUTCOME) {
            throw new ApiException('publishing.check_first', 'Check the status with the network first, so the post isn\'t published twice.', 409);
        }
        if (! in_array($destination->status, [D::FAILED, D::NEEDS_REAUTH], true)) {
            throw new ApiException('publishing.not_retryable', 'Only failed destinations can be retried.', 409);
        }
        if ($destination->content_version_id !== $item->current_version_id) {
            throw new ApiException('publishing.not_retryable', 'The content changed since this was scheduled. Schedule it again.', 409);
        }
        $destination->forceFill(['status' => D::SCHEDULED, 'next_attempt_at' => null, 'scheduled_at' => min($destination->scheduled_at, now()), 'last_error_code' => null, 'last_error' => null])->save();
        $this->aggregator->refresh($item);
        $this->audit->record('publishing.retried', $ctx->workspace, $destination, ['account_id' => $destination->social_account_id]);
        PublishDestination::dispatch($destination->id);

        return $item->refresh();
    }

    public function check(D $destination): void
    {
        $this->engine->reconcile($destination->id);
    }

    /**
     * @param  array{scheduled_local?: string|null, timezone?: string|null}  $data
     * @return array{CarbonImmutable, string}
     */
    private function parseLocal(array $data): array
    {
        $tz = (string) ($data['timezone'] ?? '');
        $local = (string) ($data['scheduled_local'] ?? '');
        try {
            if (! in_array($tz, timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $local) !== 1) {
                throw new \InvalidArgumentException;
            }
            $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $local, $tz);
        } catch (Throwable) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['scheduled_local' => ['Choose a valid date, time and time zone.']]]);
        }
        if ($at === null || $at->lt(now()->subMinute())) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['scheduled_local' => ['Choose a time in the future, or publish now.']]]);
        }
        if ($at->gt(now()->addDays((int) config('publishing.max_schedule_days_ahead')))) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['scheduled_local' => ['Schedule at most a year ahead.']]]);
        }

        return [$at->utc(), $tz];
    }
}
