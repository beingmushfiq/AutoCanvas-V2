<?php

declare(strict_types=1);

use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\Identity\Domain\User;
use PragmaRX\Google2FA\Google2FA;

it('requires a recent password confirmation before changing two-factor settings', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/auth/user/two-factor-authentication')
        ->assertStatus(423)
        ->assertJsonPath('error.code', 'auth.password_confirmation_required');
});

it('enrols an authenticator app after confirming a code', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->postJson('/api/v1/auth/user/confirm-password', ['password' => 'correct horse battery'])->assertStatus(201);
    $this->postJson('/api/v1/auth/user/two-factor-authentication')->assertOk();
    $this->getJson('/api/v1/auth/user/two-factor-qr-code')->assertOk()->assertJsonStructure(['svg', 'url']);
    $secret = $this->getJson('/api/v1/auth/user/two-factor-secret-key')->assertOk()->json('secretKey');

    // Not active until confirmed.
    expect($user->fresh()?->hasTwoFactorEnabled())->toBeFalse();

    $this->postJson('/api/v1/auth/user/confirmed-two-factor-authentication', ['code' => '123456'])->assertStatus(422);
    $this->postJson('/api/v1/auth/user/confirmed-two-factor-authentication', [
        'code' => (new Google2FA)->getCurrentOtp($secret),
    ])->assertOk();

    expect($user->fresh()?->hasTwoFactorEnabled())->toBeTrue();
    expect(AuditEvent::query()->where('action', 'auth.two_factor_enabled')->exists())->toBeTrue();
    $this->getJson('/api/v1/auth/user/two-factor-recovery-codes')->assertOk()->assertJsonCount(8);
});
