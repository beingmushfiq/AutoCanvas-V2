<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\User;

it('returns the profile, security state and memberships', function (): void {
    [$owner, $workspace] = orgOwner(name: 'Acme');
    personalWorkspaceOf($owner);

    $this->actingAs($owner)->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.email_verified', true)
        ->assertJsonPath('data.two_factor_enabled', true)
        ->assertJsonPath('data.preferences.theme_mode', 'system')
        ->assertJsonCount(2, 'data.memberships')
        ->assertJsonPath('data.memberships.0.workspace_type', 'personal') // personal first
        ->assertJsonPath('data.memberships.1.workspace_name', 'Acme')
        ->assertJsonPath('data.memberships.1.role_keys', ['owner'])
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.two_factor_secret');
});

it('updates name, time zone and theme', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->patchJson('/api/v1/me', ['name' => 'New Name', 'timezone' => 'Europe/London', 'theme_mode' => 'dark'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name')
        ->assertJsonPath('data.timezone', 'Europe/London')
        ->assertJsonPath('data.preferences.theme_mode', 'dark');
});

it('ignores fields that are not allowed', function (): void {
    $user = User::factory()->create(['email' => 'keep@example.com']);

    $this->actingAs($user)->patchJson('/api/v1/me', ['email' => 'evil@example.com', 'email_verified_at' => null])->assertOk();

    expect($user->fresh()?->email)->toBe('keep@example.com')->and($user->fresh()?->hasVerifiedEmail())->toBeTrue();
});

it('validates profile fields', function (): void {
    $this->actingAs(User::factory()->create())->patchJson('/api/v1/me', ['timezone' => 'Nowhere/Land', 'theme_mode' => 'neon'])
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['timezone', 'theme_mode']]]]);
});
