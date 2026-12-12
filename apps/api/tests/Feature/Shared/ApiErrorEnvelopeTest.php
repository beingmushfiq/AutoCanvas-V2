<?php

declare(strict_types=1);

use App\Shared\Http\Errors\ApiException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    // Test-only routes under the API prefix exercise each error mapping.
    Route::prefix('api/v1/__test')->middleware('api')->group(function (): void {
        Route::post('validate', fn (Request $request) => $request->validate(['name' => ['required', 'string']]));
        Route::get('boom', fn () => throw new RuntimeException('SQLSTATE[HY000] password=hunter2'));
        Route::get('domain', fn () => throw new ApiException(
            'content.version_conflict', 'This content changed since you opened it.', 409, ['current_version' => 4],
        ));
        Route::get('unauthenticated', fn () => throw new AuthenticationException);
        Route::get('forbidden', fn () => throw new AuthorizationException);
        Route::get('throttled', fn () => throw new ThrottleRequestsException(
            headers: ['Retry-After' => '30'],
        ));
    });
});

it('renders unknown routes as not_found', function (): void {
    $this->getJson('/api/v1/nope')
        ->assertNotFound()
        ->assertJsonStructure(['error' => ['code', 'message', 'request_id']])
        ->assertJsonPath('error.code', 'not_found');
});

it('renders validation failures with field details', function (): void {
    $this->postJson('/api/v1/__test/validate', [])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['name']]]]);
});

it('hides internals of unexpected exceptions', function (): void {
    $response = $this->getJson('/api/v1/__test/boom')
        ->assertStatus(500)
        ->assertJsonPath('error.code', 'server_error');

    expect($response->getContent())
        ->not->toContain('SQLSTATE')
        ->not->toContain('hunter2')
        ->not->toContain('trace');
});

it('renders domain API exceptions with their code, status and details', function (): void {
    $this->getJson('/api/v1/__test/domain')
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'content.version_conflict')
        ->assertJsonPath('error.details.current_version', 4);
});

it('maps auth, permission, method and rate-limit failures', function (): void {
    $this->getJson('/api/v1/__test/unauthenticated')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
    $this->getJson('/api/v1/__test/forbidden')->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    $this->deleteJson('/api/v1/health/live')->assertStatus(405)->assertJsonPath('error.code', 'method_not_allowed');
    $this->getJson('/api/v1/__test/throttled')
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited')
        ->assertHeader('Retry-After', '30');
});

it('returns JSON errors even when the client does not ask for JSON', function (): void {
    $this->get('/api/v1/nope')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('error.code', 'not_found');
});

it('maps CSRF failures to auth.session_expired', function (): void {
    Route::get('api/v1/__test/csrf', fn () => throw new TokenMismatchException)->middleware('api');

    $this->getJson('/api/v1/__test/csrf')->assertStatus(419)->assertJsonPath('error.code', 'auth.session_expired');
});
