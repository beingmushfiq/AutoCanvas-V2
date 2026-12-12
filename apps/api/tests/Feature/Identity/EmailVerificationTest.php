<?php

declare(strict_types=1);

use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\Identity\Domain\User;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use Illuminate\Support\Facades\Notification;

/** Turns the emailed web-app link back into the API call the web app makes. */
function verificationApiPath(User $user): string
{
    $mail = (new VerifyEmailNotification)->toMail($user);
    $url = (string) $mail->actionUrl;
    expect($url)->toStartWith('http://localhost:5173/verify-email#');
    parse_str((string) parse_url($url, PHP_URL_FRAGMENT), $p);

    return "/api/v1/auth/email/verify/{$p['id']}/{$p['hash']}?expires={$p['expires']}&signature={$p['signature']}";
}

it('verifies the email from the emailed link', function (): void {
    $user = User::factory()->unverified()->create();

    $this->postJson(verificationApiPath($user))->assertNoContent();

    expect($user->fresh()?->hasVerifiedEmail())->toBeTrue();
    expect(AuditEvent::query()->where('action', 'user.email_verified')->where('subject_id', $user->id)->exists())->toBeTrue();
});

it('is harmless to repeat', function (): void {
    $user = User::factory()->unverified()->create();
    $path = verificationApiPath($user);
    $this->postJson($path)->assertNoContent();
    $this->postJson($path)->assertNoContent();
});

it('rejects a tampered, mismatched or expired link', function (): void {
    $user = User::factory()->unverified()->create();
    $path = verificationApiPath($user);

    $this->postJson($path.'x')->assertForbidden()->assertJsonPath('error.code', 'auth.verification_link_invalid');
    $this->postJson(preg_replace('#/verify/[^/]+/#', '/verify/'.User::factory()->create()->id.'/', $path))->assertForbidden();

    $this->travel(61)->minutes();
    $this->postJson($path)->assertForbidden();
    expect($user->fresh()?->hasVerifiedEmail())->toBeFalse();
});

it('resends the verification email to a signed-in unverified user', function (): void {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->postJson('/api/v1/auth/email/verification-notification')->assertStatus(202);

    Notification::assertSentTo($user, VerifyEmailNotification::class);
});
