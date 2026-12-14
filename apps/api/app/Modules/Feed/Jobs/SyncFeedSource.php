<?php

declare(strict_types=1);

namespace App\Modules\Feed\Jobs;

use App\Modules\Feed\Application\SourceSyncer;
use App\Modules\Feed\Domain\FeedSource;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class SyncFeedSource implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(public readonly string $sourceId)
    {
        $this->onQueue('feeds');
    }

    public function uniqueId(): string
    {
        return $this->sourceId;
    }

    public function handle(SourceSyncer $syncer): void
    {
        $source = FeedSource::query()->find($this->sourceId);
        if ($source !== null) {
            $syncer->sync($source);
        }
    }
}
