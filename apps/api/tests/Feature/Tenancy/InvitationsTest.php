<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Invitation;
use App\Modules\Tenancy\Notifications\InvitationAcceptedNotification;
use App\Modules\Tenancy\Notifications\WorkspaceInvitationNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

/** Sends an invitation through the API and returns the token from the email. */
function inviteAndCaptureToken($test, User $inviter, $workspace, string $email, string $role = 'editor'): string
{
    $test->actingAs($inviter)->postJson("/api/v1/workspaces/{$workspace->id}/invitations", ['email' => $email, 'role_key' => $role])
        ->assertCreated();

    $token = '';
    $capture = function (WorkspaceInvitationNotification $n, array $channels, object $notifiable) use (&$token): bool {
        $url = (string) $n->toMail($notifiable)->actionUrl;
        parse_str((string) parse_url($url, PHP_URL_FRAGMENT), $p);
        $token = $p['token'];

        return str_starts_with($url, 'http://localhost:5173/invitations/accept#');
    };
    $existing = User::query()->where('email', strtolower($email))->first();
    $existing
        ? Notification::assertSentTo($existing, WorkspaceInvitationNotification::class, $capture)
        : Notification::assertSentOnDemand(WorkspaceInvitationNotification::class, $capture);

    return $token;
}

it('emails an invitation link and stores only a hash of the token', function (): void {
    [$owner, $workspace] = orgOwner();
    $token = inviteAndCaptureToken($this, $owner, $workspace, 'New.Person@example.com');

    $invitation = Invitation::query()->sole();
    expect($invitation->email)->toBe('new.person@example.com')
        ->and($invitation->token_hash)->toBe(hash('sha256', $token))
        ->and($invitation->token_hash)->not->toBe($token);

    $this->getJson("/api/v1/workspaces/{$workspace->id}/invitations")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.role_key', 'editor')->assertJsonMissingPath('data.0.token_hash');
});

it('also notifies an existing user in the app', function (): void {
    [$owner, $workspace] = orgOwner();
    $existing = User::factory()->create();

    inviteAndCaptureToken($this, $owner, $workspace, $existing->email);

    Notification::assertSentTo($existing, WorkspaceInvitationNotification::class, fn ($n, array $channels) => $channels === ['mail', 'database']);
});

it('replaces a pending invitation when re-inviting the same email', function (): void {
    [$owner, $workspace] = orgOwner();
    inviteAndCaptureToken($this, $owner, $workspace, 'twice@example.com');
    inviteAndCaptureToken($this, $owner, $workspace, 'twice@example.com', 'viewer');

    expect(Invitation::query()->pending()->count())->toBe(1)
        ->and(Invitation::query()->pending()->sole()->role->key)->toBe('viewer');
});

it('enforces who may invite whom', function (): void {
    [$owner, $workspace] = orgOwner();
    $admin = addMember($workspace, ['admin'], twoFactor: true);
    $editor = addMember($workspace, ['editor']);
    $unverifiedAdmin = addMember($workspace, ['admin'], twoFactor: true, user: User::factory()->withTwoFactor()->unverified()->create());
    $url = "/api/v1/workspaces/{$workspace->id}/invitations";

    $this->actingAs($editor)->postJson($url, ['email' => 'a@example.com', 'role_key' => 'viewer'])
        ->assertForbidden()->assertJsonPath('error.code', 'permission.denied');
    $this->actingAs($admin)->postJson($url, ['email' => 'a@example.com', 'role_key' => 'owner'])
        ->assertForbidden()->assertJsonPath('error.code', 'member.owner_required');
    $this->actingAs($unverifiedAdmin)->postJson($url, ['email' => 'a@example.com', 'role_key' => 'viewer'])
        ->assertForbidden()->assertJsonPath('error.code', 'auth.email_unverified');
    $this->actingAs($owner)->postJson($url, ['email' => $editor->email, 'role_key' => 'viewer'])
        ->assertStatus(409)->assertJsonPath('error.code', 'invitation.already_member');
});

it('shows invitation details to the token holder', function (): void {
    [$owner, $workspace] = orgOwner(name: 'Acme');
    $token = inviteAndCaptureToken($this, $owner, $workspace, 'guest@example.com');
    $this->app['auth']->forgetGuards();

    $this->postJson('/api/v1/invitations/lookup', ['token' => $token])
        ->assertOk()
        ->assertJsonPath('data.workspace_name', 'Acme')
        ->assertJsonPath('data.email', 'guest@example.com')
        ->assertJsonPath('data.role_key', 'editor');

    $this->postJson('/api/v1/invitations/lookup', ['token' => str_repeat('x', 48)])
        ->assertNotFound()->assertJsonPath('error.code', 'invitation.not_found');
});

it('lets the invited person join with the invited role and tells the inviter', function (): void {
    [$owner, $workspace] = orgOwner();
    $token = inviteAndCaptureToken($this, $owner, $workspace, 'guest@example.com');
    $guest = User::factory()->create(['email' => 'guest@example.com']);

    $this->actingAs($guest)->postJson('/api/v1/invitations/accept', ['token' => $token])
        ->assertOk()
        ->assertJsonPath('data.id', $workspace->id)
        ->assertJsonPath('data.membership.role_keys', ['editor']);

    Notification::assertSentTo($owner, InvitationAcceptedNotification::class);
    // A used link cannot be used again.
    $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertNotFound();
});

it('refuses acceptance by a different account', function (): void {
    [$owner, $workspace] = orgOwner();
    $token = inviteAndCaptureToken($this, $owner, $workspace, 'guest@example.com');

    $this->actingAs(User::factory()->create(['email' => 'someone.else@example.com']))
        ->postJson('/api/v1/invitations/accept', ['token' => $token])
        ->assertForbidden()->assertJsonPath('error.code', 'invitation.email_mismatch');
});

it('refuses revoked and expired invitations', function (): void {
    [$owner, $workspace] = orgOwner();
    $token = inviteAndCaptureToken($this, $owner, $workspace, 'guest@example.com');
    $invitation = Invitation::query()->sole();
    $guest = User::factory()->create(['email' => 'guest@example.com']);

    $this->actingAs($owner)->deleteJson("/api/v1/workspaces/{$workspace->id}/invitations/{$invitation->id}")->assertNoContent();
    $this->actingAs($guest)->postJson('/api/v1/invitations/accept', ['token' => $token])->assertNotFound();

    $token2 = inviteAndCaptureToken($this, $owner, $workspace, 'guest@example.com');
    $this->travel(8)->days();
    $this->actingAs($guest)->postJson('/api/v1/invitations/accept', ['token' => $token2])->assertNotFound();
});
