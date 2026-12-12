<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\User;
use App\Modules\Identity\Notifications\ExistingAccountNotice;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

$payload = fn (array $overrides = []) => array_merge([
    'name' => 'Rafi Ahmed',
    'email' => 'Rafi@Example.com',
    'password' => 'a long enough password',
    'password_confirmation' => 'a long enough password',
    'timezone' => 'Asia/Dhaka',
], $overrides);

it('creates an unverified account with a personal workspace and sends a verification email', function () use ($payload): void {
    $this->postJson('/api/v1/auth/register', $payload())
        ->assertStatus(202)
        ->assertExactJson(['status' => 'verification_sent', 'message' => 'Check your email for a link to verify your address, then sign in.']);

    $user = User::query()->where('email', 'rafi@example.com')->firstOrFail(); // normalised to lower case
    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->timezone)->toBe('Asia/Dhaka')
        ->and($user->preference?->theme_mode)->toBe('system');

    $personal = Workspace::query()->where('owner_user_id', $user->id)->firstOrFail();
    expect($personal->type->value)->toBe('personal')
        ->and(membershipOf($user, $personal)->roleKeys())->toBe(['owner']);

    Notification::assertSentTo($user, VerifyEmailNotification::class);
});

it('does not sign the new user in', function () use ($payload): void {
    $this->postJson('/api/v1/auth/register', $payload())->assertStatus(202);
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('answers identically for an existing email and notifies the owner instead', function () use ($payload): void {
    $existing = User::factory()->create(['email' => 'rafi@example.com']);

    $first = $this->postJson('/api/v1/auth/register', $payload())->assertStatus(202);
    expect($first->json())->toBe([
        'status' => 'verification_sent',
        'message' => 'Check your email for a link to verify your address, then sign in.',
    ]);
    expect(User::query()->count())->toBe(1);
    Notification::assertSentTo($existing, ExistingAccountNotice::class);
    Notification::assertNotSentTo($existing, VerifyEmailNotification::class);
});

it('rejects weak passwords and invalid fields', function () use ($payload): void {
    $this->postJson('/api/v1/auth/register', $payload(['password' => 'short', 'password_confirmation' => 'short', 'timezone' => 'Mars/Base']))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['details' => ['fields' => ['password', 'timezone']]]]);
});

it('rate-limits registration attempts', function () use ($payload): void {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/register', $payload(['email' => "user{$i}@example.com"]))->assertStatus(202);
    }
    $this->postJson('/api/v1/auth/register', $payload(['email' => 'user6@example.com']))
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'rate_limited');
});
