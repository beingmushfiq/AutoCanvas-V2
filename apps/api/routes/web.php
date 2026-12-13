<?php

declare(strict_types=1);

use App\Modules\SocialConnections\Http\Controllers\OAuthCallbackController;
use Illuminate\Support\Facades\Route;

// The API is consumed by the separate React app (apps/web). No server-rendered pages.
Route::get('/', fn () => response()->json([
    'name' => config('app.name'),
    'api' => '/api/v1',
]));

// Browser redirect target for OAuth providers. In the "web" group so the signed-in session cookie
// identifies the user; the single-use state must also belong to that user.
Route::get('/api/v1/oauth/{provider}/callback', OAuthCallbackController::class)
    ->where('provider', '[a-z_]{2,40}')
    ->middleware('throttle:oauth-callback')
    ->name('oauth.callback');
