<?php

declare(strict_types=1);

namespace App\Shared\Http\Controllers;

use App\Shared\Health\ReadinessCheck;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class HealthController
{
    public function live(): JsonResponse
    {
        return new JsonResponse(['status' => 'ok']);
    }

    public function ready(ReadinessCheck $readiness): JsonResponse
    {
        $results = $readiness->run();
        $allAvailable = ! in_array(false, $results, true);

        return new JsonResponse(
            [
                'status' => $allAvailable ? 'ok' : 'unavailable',
                'checks' => array_map(fn (bool $ok): string => $ok ? 'ok' : 'unavailable', $results),
            ],
            $allAvailable ? 200 : 503,
            ['Cache-Control' => 'no-store'],
        );
    }

    /**
     * Operational gauges for monitoring. Guarded by a bearer token; when no token is
     * configured the endpoint answers 404 so it is indistinguishable from absent.
     */
    public function metrics(Request $request, QueueFactory $queue): JsonResponse
    {
        $token = (string) config('monitoring.metrics_token');
        $provided = (string) $request->bearerToken();
        if ($token === '' || ! hash_equals($token, $provided)) {
            abort(404);
        }

        $key = (string) config('monitoring.scheduler_heartbeat_key');
        $lastRun = Cache::get($key);
        $lastRunAt = is_int($lastRun) ? $lastRun : (is_numeric($lastRun) ? (int) $lastRun : null);
        $staleAfter = (int) config('monitoring.scheduler_stale_after_seconds');
        $stale = $lastRunAt === null || (Carbon::now()->getTimestamp() - $lastRunAt) > $staleAfter;

        return new JsonResponse(
            [
                'app' => ['env' => (string) config('app.env')],
                'features' => array_map(static fn ($on): bool => (bool) $on, (array) config('features')),
                'providers' => [
                    'whatsapp' => (string) config('whatsapp.provider'),
                    'website' => array_values((array) config('website.providers')),
                    'billing' => (string) config('billing.gateway'),
                ],
                'queue' => [
                    'connection' => (string) config('queue.default'),
                    'pending' => $this->queueDepth($queue),
                ],
                'scheduler' => [
                    'last_run_at' => $lastRunAt === null ? null : Carbon::createFromTimestamp($lastRunAt)->toIso8601String(),
                    'stale' => $stale,
                ],
            ],
            200,
            ['Cache-Control' => 'no-store'],
        );
    }

    private function queueDepth(QueueFactory $queue): ?int
    {
        try {
            return $queue->connection()->size();
        } catch (Throwable) {
            // A metrics read never fails because the queue backend is briefly unreachable.
            return null;
        }
    }
}
