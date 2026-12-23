<?php

declare(strict_types=1);

namespace App\Modules\Demo\Console;

use App\Modules\Demo\Application\DemoSandboxes;
use Illuminate\Console\Command;

final class PruneDemoSandboxes extends Command
{
    protected $signature = 'demo:prune';

    protected $description = 'Delete live demo sandboxes that have expired, with everything in them';

    public function handle(DemoSandboxes $sandboxes): int
    {
        $this->info("Removed {$sandboxes->pruneExpired()} expired demo sandbox(es).");

        return self::SUCCESS;
    }
}
