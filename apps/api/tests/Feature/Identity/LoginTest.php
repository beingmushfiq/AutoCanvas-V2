<?php

declare(strict_types=1);

use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\Identity\Domain\User;

it('signs in with email and password', function (): void {
    $user = User::factory()->create(['email' => 'nadia@example.com']);

    $this->postJson('/api/v1/auth/login', ['email' => 'NADIA@example.com', 'password' => 'correct horse battery'])
        ->assertOk()
        ->assertExactJson(['two_factor' => false]);

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);
});

it('gives the same answer for a wrong password and an unknown email', function (): void {
    User::factory()->create(['email' => 'nadia@example.com']);

    $wrongPassword = $this->postJson('/api/v1/auth/login', ['email' => 'nadia@example.com', 'password' => 'nope nope nope'])->assertStatus(422);
    $unknown = $this->postJson('/api/v1/auth/login', ['email' => 'ghost@example.com', 'password' => 'nope nope nope'])->assertStatus(422);

    expect($wrongPassword->json('error.details'))->toBe($unknown->json('error.details'));
    $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
});

it('locks out repeated failures', function (): void {
    User::factory()->create(['email' => 'nadia@example.com']);
    foreach (range(1, 5) as $_) {
        $this->postJson('/api/v1/auth/login', ['email' => 'nadia@example.com', 'password' => 'wrong wrong wrong']);
    }

    $this->postJson('/api/v1/auth/login', ['email' => 'nadia@example.com', 'password' => 'correct horse battery'])
        ->assertStatus(429);
});

it('requires the second factor when two-factor is enabled', function (): void {
    $user = User::factory()->withTwoFactor()->create();

    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct horse battery'])
        ->assertOk()->assertExactJson(['two_factor' => true]);
    $this->getJson('/api/v1/me')->assertUnauthorized();

    $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'])->assertStatus(422);
    $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => currentTotp()])->assertNoContent();
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.two_factor_enabled', true);
});

it('accepts a recovery code once', function (): void {
    $user = User::factory()->withTwoFactor()->create();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct horse battery']);

    $this->postJson('/api/v1/auth/two-factor-challenge', ['recovery_code' => 'recovery-code-1'])->assertNoContent();

    expect($user->fresh()?->recoveryCodes())->not->toContain('recovery-code-1');
});

it('signs out', function (): void {
    $user = User::factory()->create();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct horse battery'])->assertOk();

    $this->postJson('/api/v1/auth/logout')->assertNoContent();

    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('audits sign-ins without storing the raw IP address', function (): void {
    $user = User::factory()->create();
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'correct horse battery'], ['REMOTE_ADDR' => '203.0.113.7']);

    $event = AuditEvent::query()->where('action', 'auth.login')->firstOrFail();
    expect($event->actor_id)->toBe($user->id)
        ->and($event->ip_hash)->toHaveLength(64)
        ->and($event->ip_hash)->not->toContain('203.0.113.7')
        ->and($event->request_id)->toStartWith('req_');
});
