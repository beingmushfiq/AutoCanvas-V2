<?php

declare(strict_types=1);

namespace App\Shared\Http\Controllers;

use App\Shared\Health\ReadinessCheck;
use Illuminate\Http\JsonResponse;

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
}
