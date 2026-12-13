<?php

declare(strict_types=1);

namespace App\Modules\Media\Jobs;

use App\Modules\Media\Application\MediaStorage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Removes stored objects after an asset is deleted from the library. */
final class DeleteMediaFiles implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @param list<string> $keys */
    public function __construct(public readonly array $keys)
    {
        $this->onQueue('media');
    }

    public function handle(MediaStorage $storage): void
    {
        $storage->delete($this->keys);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60, 300];
    }
}
