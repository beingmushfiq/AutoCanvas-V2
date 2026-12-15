<?php

declare(strict_types=1);

namespace App\Modules\Automation\Jobs;

use App\Modules\Automation\Application\RunExecutor;
use App\Modules\Automation\Domain\WorkflowRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class ExecuteRun implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 300;

    public function __construct(public readonly string $runId)
    {
        $this->onQueue('automation');
    }

    public function uniqueId(): string
    {
        return $this->runId;
    }

    public function handle(RunExecutor $executor): void
    {
        $run = WorkflowRun::query()->find($this->runId);
        if ($run !== null) {
            $executor->execute($run);
        }
    }
}
