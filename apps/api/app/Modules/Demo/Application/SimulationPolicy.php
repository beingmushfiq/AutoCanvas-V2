<?php

declare(strict_types=1);

namespace App\Modules\Demo\Application;

use App\Modules\Tenancy\Domain\Workspace;

/**
 * Where simulated providers may be used (D-235, refining D-058 and D-081). Outside production they
 * follow their own switches, as before. In production they stay off for every real workspace and
 * are allowed only inside a live demo sandbox, so a customer never sees simulated data.
 */
final class SimulationPolicy
{
    public static function allowsTestNetwork(?Workspace $workspace): bool
    {
        if ((bool) config('connectors.test_network_enabled') && ! app()->isProduction()) {
            return true;
        }

        return $workspace?->isDemo() === true && (bool) config('demo.enabled');
    }

    public static function allowsSimulatedAi(?Workspace $workspace): bool
    {
        if ((bool) config('ai.providers.simulated.enabled')) {
            return true;
        }

        return $workspace?->isDemo() === true && (bool) config('demo.enabled');
    }

    /** Whether the simulated connector should be registered at all in this environment. */
    public static function registersTestNetwork(): bool
    {
        return ((bool) config('connectors.test_network_enabled') && ! app()->isProduction()) || (bool) config('demo.enabled');
    }
}
