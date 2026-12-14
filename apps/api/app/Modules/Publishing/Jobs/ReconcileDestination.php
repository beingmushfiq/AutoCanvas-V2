<?php

declare(strict_types=1);

namespace App\Modules\Publishing\Jobs;

use App\Modules\Publishing\Application\PublishingEngine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class ReconcileDestination implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(public readonly string $destinationId)
    {
        $this->onQueue('publishing');
    }

    public function uniqueId(): string
    {
        return $this->destinationId;
    }

    public function handle(PublishingEngine $engine): void
    {
        $engine->reconcile($this->destinationId);
    }
}
