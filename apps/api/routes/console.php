<?php

declare(strict_types=1);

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
