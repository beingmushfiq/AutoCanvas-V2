<?php

declare(strict_types=1);

use App\Shared\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

// Mounted at /api/v1 (see bootstrap/app.php). Keep in step with contracts/openapi.yaml.

Route::prefix('health')->group(function (): void {
    Route::get('live', [HealthController::class, 'live'])->name('health.live');
    Route::get('ready', [HealthController::class, 'ready'])->name('health.ready');
});
