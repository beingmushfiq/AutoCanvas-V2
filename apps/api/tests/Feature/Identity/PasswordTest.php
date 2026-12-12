<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('answers the same whether or not the account exists', function (): void {
    Notification::fake();
    $user = User::factory()->create();

    $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
    $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ghost@example.com'])->assertOk();
    $throttled = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

    expect($known->json())->toBe($unknown->json())->toBe($throttled->json());
    Notification::assertSentToTimes($user, ResetPassword::class, 1);
});

it('resets the password from the emailed link and ends every session', function (): void {
    Notification::fake();
    $user = User::factory()->create();
    DB::table('sessions')->insert(['id' => 'old-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email]);

    $url = '';
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user, &$url): bool {
        $url = (string) $n->toMail($user)->actionUrl;

        return true;
    });
    expect($url)->toStartWith('http://localhost:5173/reset-password#');
    parse_str((string) parse_url($url, PHP_URL_FRAGMENT), $p);

    $this->postJson('/api/v1/auth/reset-password', [
        'token' => $p['token'], 'email' => $p['email'],
        'password' => 'a brand new passphrase', 'password_confirmation' => 'a brand new passphrase',
    ])->assertOk();

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
    $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'a brand new passphrase'])->assertOk();
});

it('changes the password when the current one is correct', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->putJson('/api/v1/auth/user/password', [
        'current_password' => 'wrong', 'password' => 'another long password', 'password_confirmation' => 'another long password',
    ])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => ['current_password']]]]);

    $this->actingAs($user)->putJson('/api/v1/auth/user/password', [
        'current_password' => 'correct horse battery', 'password' => 'another long password', 'password_confirmation' => 'another long password',
    ])->assertOk();
});
