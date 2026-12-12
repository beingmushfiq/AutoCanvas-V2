<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// The API is consumed by the separate React app (apps/web). No server-rendered pages.
Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'api' => '/api/v1',
]));
