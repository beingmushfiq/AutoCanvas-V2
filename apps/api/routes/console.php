<?php

declare(strict_types=1);

use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\Publishing\Jobs\PublishDestination;
use App\Modules\Publishing\Jobs\ReconcileDestination;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\SocialConnections\Jobs\RefreshConnectionToken;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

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
