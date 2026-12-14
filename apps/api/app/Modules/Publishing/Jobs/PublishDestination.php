<?php

declare(strict_types=1);

namespace App\Modules\Publishing\Jobs;

use App\Modules\Publishing\Application\PublishingEngine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Carries only the destination id. Duplicate deliveries are harmless: the engine claims the row
 * atomically and the provider deduplicates by idempotency key.
 */
final class PublishDestination implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Retries are decided by the engine, never by re-running a half-finished attempt. */
    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly string $destinationId)
    {
        $this->onQueue('publishing');
    }

    public function handle(PublishingEngine $engine): void
    {
        $engine->publish($this->destinationId);
    }
}
