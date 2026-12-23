<?php

declare(strict_types=1);

use App\Modules\Ai\Domain\AiGenerationJob;
use App\Modules\Ai\Domain\AiImageJob;
use App\Modules\Analytics\Application\AnalyticsSyncer;
use App\Modules\Automation\Application\AutomationEvents;
use App\Modules\Automation\Application\AutomationService;
use App\Modules\Automation\Domain\Workflow;
use App\Modules\Automation\Domain\WorkflowRun;
use App\Modules\Automation\Jobs\ExecuteRun;
use App\Modules\Billing\Application\BillingService;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Feed\Application\FeedSourceService;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Feed\Domain\FeedSave;
use App\Modules\Feed\Domain\FeedSource;
use App\Modules\Feed\Jobs\SyncFeedSource;
use App\Modules\Identity\Domain\User;
use App\Modules\Inbox\Application\InboxSyncer;
use App\Modules\Inbox\Jobs\SyncAccountStream;
use App\Modules\LocalPresence\Application\LocalPresence;
use App\Modules\PlatformAdmin\Application\PlatformAudit;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\Publishing\Jobs\PublishDestination;
use App\Modules\Publishing\Jobs\ReconcileDestination;
use App\Modules\SocialConnections\Domain\ProviderSyncState;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\SocialConnections\Jobs\RecheckConnection;
use App\Modules\SocialConnections\Jobs\RefreshConnectionToken;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Ugc\Application\RightsService;
use App\Modules\Website\Application\Releases;
use App\Modules\Website\Domain\WebsiteCollectionEntry;
use App\Modules\Website\Domain\WebsiteProject;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Heartbeat: each minute the scheduler fires, record the time so readiness and the metrics
// endpoint can tell whether cron is still running (DEVELOPMENT_PLAN Stage 12).
Schedule::call(function (): void {
    Cache::put((string) config('monitoring.scheduler_heartbeat_key'), now()->getTimestamp(), now()->addHour());
})->everyMinute()->name('monitoring:heartbeat')->withoutOverlapping();

// Refresh provider tokens before they expire, so scheduled work never meets an expired token.
Artisan::command('connections:refresh-expiring', function (): void {
    $due = SocialConnection::query()
        ->where('status', SocialConnection::ACTIVE)
        ->whereNotNull('token_expires_at')
        ->where('token_expires_at', '<=', now()->addMinutes((int) config('connectors.refresh_ahead_minutes') + 10))
        ->pluck('id');
    $due->each(fn (string $id) => RefreshConnectionToken::dispatch($id));
    $this->info("Queued {$due->count()} token refresh(es).");
})->purpose('Queue refreshes for provider tokens that expire soon');

Schedule::command('connections:refresh-expiring')->everyTenMinutes()->withoutOverlapping();

// Relay committed publishing work to the queue (the destinations table is the outbox), and
// recover anything a crashed worker left mid-publish.
Artisan::command('publishing:dispatch-due', function (): void {
    $D = PublishingDestination::class;
    // A claim whose worker died: the request may have been sent, so reconcile, never re-send.
    $D::query()->where('status', $D::PUBLISHING)->where('locked_until', '<', now())
        ->update(['status' => $D::UNKNOWN_OUTCOME, 'next_check_at' => now(), 'last_error_code' => 'worker_lost']);

    $due = $D::query()->where('status', $D::SCHEDULED)->where('scheduled_at', '<=', now())
        ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
        ->limit(500)->pluck('id');
    $due->each(fn (string $id) => PublishDestination::dispatch($id));

    $checks = $D::query()->whereIn('status', [$D::PROVIDER_PROCESSING, $D::UNKNOWN_OUTCOME])
        ->where('next_check_at', '<=', now())->limit(500)->pluck('id');
    $checks->each(fn (string $id) => ReconcileDestination::dispatch($id));

    $this->info("Queued {$due->count()} publish(es) and {$checks->count()} status check(s).");
})->purpose('Queue due publishing and status checks');

Schedule::command('publishing:dispatch-due')->everyMinute()->withoutOverlapping();

// Feed: make sure connected accounts have sources, then fetch whatever is due.
Artisan::command('feeds:sync-due', function (FeedSourceService $sources): void {
    SocialAccount::query()->where('status', 'active')->distinct()->pluck('workspace_id')
        ->each(fn (string $id) => $sources->ensureConnectedSources(Workspace::query()->findOrFail($id)));
    $S = FeedSource::class;
    $due = $S::query()->where('status', '!=', $S::PAUSED)
        ->where(fn ($q) => $q->whereNull('next_fetch_at')->orWhere('next_fetch_at', '<=', now()))
        ->orderBy('next_fetch_at')->limit(200)->pluck('id');
    $due->each(fn (string $id) => SyncFeedSource::dispatch($id));
    $this->info("Queued {$due->count()} feed source(s).");
})->purpose('Queue feed sources that are due for fetching');

// Feed items are kept 90 days unless someone saved them.
Artisan::command('feeds:prune', function (): void {
    $deleted = FeedItem::query()->where('collected_at', '<', now()->subDays(90))
        ->whereNotIn('id', FeedSave::query()->select('feed_item_id'))->delete();
    $this->info("Removed {$deleted} old feed item(s).");
})->purpose('Remove unsaved feed items older than 90 days');

Schedule::command('feeds:sync-due')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('feeds:prune')->daily();
Schedule::command('demo:prune')->hourly()->withoutOverlapping();

// AI: a generation whose worker died is failed and its credits released (nothing was charged).
Artisan::command('ai:recover-stuck', function (CreditLedger $ledger): void {
    $J = AiGenerationJob::class;
    $stuck = $J::query()->where('status', $J::RUNNING)->where('started_at', '<', now()->subMinutes(15))->get();
    foreach ($stuck as $job) {
        $ws = Workspace::query()->findOrFail($job->workspace_id);
        $ledger->settle($ws, $job->id, $job->reserved_credits, 0, ['ai_generation_job_id' => $job->id, 'note' => 'Released: generation timed out']);
        $job->forceFill(['status' => $J::FAILED, 'error_code' => 'ai.timed_out', 'error_message' => 'The generation took too long and was stopped. No credits were charged.', 'completed_at' => now()])->save();
    }
    $I = AiImageJob::class;
    $stuckImages = $I::query()->where('status', $I::RUNNING)->where('started_at', '<', now()->subMinutes(15))->get();
    foreach ($stuckImages as $job) {
        $ws = Workspace::query()->findOrFail($job->workspace_id);
        $ledger->settle($ws, "img:{$job->id}", $job->reserved_credits, 0, ['provider_key' => $job->provider_key, 'billing_route' => $job->billing_route, 'note' => 'Released: image generation timed out']);
        $job->forceFill(['status' => $I::FAILED, 'error_code' => 'ai.timed_out', 'error_message' => 'The image generation took too long and was stopped. No credits were charged.', 'completed_at' => now()])->save();
    }
    $this->info("Recovered {$stuck->count()} generation(s) and {$stuckImages->count()} image job(s).");
})->purpose('Fail AI generations stuck in running and release their credits');

Schedule::command('ai:recover-stuck')->everyFiveMinutes()->withoutOverlapping();

// Inbox and analytics: pull what's due for each connected account whose network supports it.
Artisan::command('accounts:sync-due {stream}', function (InboxSyncer $inbox, AnalyticsSyncer $analytics): void {
    $stream = $this->argument('stream');
    if (! in_array($stream, ['inbox', 'analytics'], true)) {
        $this->error('Stream must be inbox or analytics.');

        return;
    }
    $count = 0;
    foreach (SocialAccount::query()->where('status', 'active')->cursor() as $account) {
        $supports = $stream === 'inbox' ? $inbox->supports($account) : $analytics->supports($account);
        $state = ProviderSyncState::query()->where('social_account_id', $account->id)->where('stream', $stream)->first();
        if ($supports && ($state === null || $state->next_sync_at === null || $state->next_sync_at->isPast())) {
            SyncAccountStream::dispatch($account->id, $stream);
            $count++;
        }
    }
    $this->info("Queued {$count} {$stream} sync(s).");
})->purpose('Queue inbox or analytics pulls that are due');

Schedule::command('accounts:sync-due inbox')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('accounts:sync-due analytics')->hourly()->withoutOverlapping();

// Keep account permissions fresh: re-check connections whose stored checks expire within two hours.
Artisan::command('connections:recheck-capabilities', function (): void {
    $ids = SocialConnection::query()->where('status', 'active')
        ->whereHas('accounts.capabilities', fn ($q) => $q->where('expires_at', '<', now()->addHours(2)))
        ->pluck('id');
    $ids->each(fn (string $id) => RecheckConnection::dispatch($id));
    $this->info("Queued {$ids->count()} permission re-check(s).");
})->purpose('Re-check account permissions before they expire');

Schedule::command('connections:recheck-capabilities')->hourly()->withoutOverlapping();

// Automation: start scheduled workflows that are due, and resume runs that were waiting (quiet hours, cooldown).
Artisan::command('automation:tick', function (AutomationEvents $events): void {
    $W = Workflow::class;
    $due = $W::query()->where('status', 'active')->whereNotNull('next_run_at')->where('next_run_at', '<=', now())->with('currentVersion')->get();
    foreach ($due as $workflow) {
        $config = $workflow->currentVersion?->definition['trigger']['config'] ?? null;
        if (! is_array($config)) {
            continue;
        }
        $events->start($workflow, 'schedule', 'schedule:'.$workflow->next_run_at?->toIso8601String(), ['title' => 'Scheduled run'], false);
        $workflow->forceFill(['next_run_at' => AutomationService::nextRun($config)])->save();
    }
    $resumed = WorkflowRun::query()->where('status', 'waiting')->whereNotNull('resume_at')->where('resume_at', '<=', now())->pluck('id');
    $resumed->each(fn (string $id) => ExecuteRun::dispatch($id));
    $this->info("Started {$due->count()} scheduled run(s); resumed {$resumed->count()}.");
})->purpose('Start due scheduled workflows and resume waiting runs');

Schedule::command('automation:tick')->everyMinute()->withoutOverlapping();

// Billing: suspend plans whose grace period ran out; with the simulated gateway, also renew or end
// subscriptions at the end of their period (Stripe does that itself and tells us by webhook).
Artisan::command('billing:tick', function (BillingService $billing): void {
    $billing->tick();
})->purpose('Advance subscription states that depend on time');

Schedule::command('billing:tick')->hourly()->withoutOverlapping();

// UGC: warn the brand team before creator licences end.
Artisan::command('ugc:rights-check', function (RightsService $rights): void {
    $this->info($rights->warnExpiring().' licence(s) ending soon.');
})->purpose('Warn about UGC licences ending soon');

Schedule::command('ugc:rights-check')->dailyAt('07:00')->withoutOverlapping();

// Website Studio: check that live sites answer and refresh their domains' certificate status.
Artisan::command('websites:check-health', function (Releases $releases): void {
    $projects = WebsiteProject::query()->whereNotNull('live_release_id')->orderBy('health_checked_at')->limit(200)->get();
    foreach ($projects as $project) {
        try {
            $releases->checkHealth($project);
        } catch (Throwable $e) {
            report($e);
        }
    }
    $this->info("Checked {$projects->count()} site(s).");
})->purpose('Check live websites and refresh certificate status');

Schedule::command('websites:check-health')->everyFifteenMinutes()->withoutOverlapping();

// Website Studio: publish scheduled CMS collection entries whose time has arrived.
Artisan::command('websites:publish-scheduled', function (): void {
    $count = WebsiteCollectionEntry::query()
        ->where('status', 'scheduled')
        ->whereNotNull('publish_at')
        ->where('publish_at', '<=', now())
        ->update(['status' => 'published', 'published_at' => now()]);
    $this->info("Published {$count} scheduled collection entry(ies).");
})->purpose('Publish scheduled website CMS collection entries');

Schedule::command('websites:publish-scheduled')->everyFiveMinutes()->withoutOverlapping();

// Local presence: delete Google-sourced content past its 30-day retention (D-160).
Artisan::command('gbp:purge-expired', function (): void {
    $n = LocalPresence::purgeExpired();
    $this->info("Purged {$n['reviews']} review(s) and {$n['profiles']} profile(s).");
})->purpose('Delete Business Profile content past its retention expiry');

Schedule::command('gbp:purge-expired')->hourly()->withoutOverlapping();

// Platform Operator management: CLI-only, never assignable through HTTP or mass assignment.
Artisan::command('operator:grant {email}', function (string $email): void {
    $user = User::query()->where('email', $email)->first();
    if ($user === null) {
        $this->error("No user found with email {$email}.");

        return;
    }
    $user->forceFill(['is_platform_operator' => true])->save();
    PlatformAudit::record(null, 'operator.granted', 'User', $user->id, 'Granted via CLI');
    $this->info("Granted platform operator access to {$email}. Confirmed TOTP 2FA is still required to access /admin.");
})->purpose('Grant platform operator access to a user (CLI-only)');

Artisan::command('operator:revoke {email}', function (string $email): void {
    $user = User::query()->where('email', $email)->first();
    if ($user === null) {
        $this->error("No user found with email {$email}.");

        return;
    }
    $user->forceFill(['is_platform_operator' => false])->save();
    PlatformAudit::record(null, 'operator.revoked', 'User', $user->id, 'Revoked via CLI');
    $this->info("Revoked platform operator access from {$email}.");
})->purpose('Revoke platform operator access from a user (CLI-only)');
