<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Jobs;

use App\Modules\Analytics\Application\AnalyticsSyncer;
use App\Modules\Inbox\Application\InboxSyncer;
use App\Modules\SocialConnections\Domain\SocialAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Pulls one stream (inbox or analytics) for one account. */
final class SyncAccountStream implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(public readonly string $accountId, public readonly string $stream)
    {
        $this->onQueue('sync');
    }

    public function uniqueId(): string
    {
        return "{$this->stream}:{$this->accountId}";
    }

    public function handle(InboxSyncer $inbox, AnalyticsSyncer $analytics): void
    {
        $account = SocialAccount::query()->find($this->accountId);
        if ($account === null) {
            return;
        }
        $this->stream === 'inbox' ? $inbox->sync($account) : $analytics->sync($account);
    }
}
