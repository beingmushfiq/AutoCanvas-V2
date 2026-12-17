<?php

declare(strict_types=1);

namespace App\Modules\Website\Jobs;

use App\Modules\Website\Application\Releases;
use App\Modules\Website\Domain\WebsiteRelease;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Uploads a release and then checks on it every 15 seconds until the host finishes. */
final class DeployWebsiteRelease implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 45;

    public function __construct(public readonly string $releaseId)
    {
        $this->onQueue('website');
    }

    public function handle(Releases $releases): void
    {
        $release = WebsiteRelease::query()->find($this->releaseId);
        if ($release !== null && ! $releases->advance($release)) {
            $this->release(15);
        }
    }
}
