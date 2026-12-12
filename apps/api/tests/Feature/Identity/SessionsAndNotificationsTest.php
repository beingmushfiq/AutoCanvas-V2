<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Notifications\InvitationAcceptedNotification;
use Illuminate\Support\Facades\DB;

function seedSession(string $id, User $user, int $ago = 0): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $user->id, 'ip_address' => '198.51.100.4',
        'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => time() - $ago,
    ]);
}

it('lists sessions with opaque ids, never the session cookie value', function (): void {
    $user = User::factory()->create();
    seedSession('raw-secret-session-id', $user);

    $response = $this->actingAs($user)->getJson('/api/v1/me/sessions')->assertOk()->assertJsonCount(1, 'data');

    expect($response->getContent())->not->toContain('raw-secret-session-id');
    expect($response->json('data.0.id'))->toHaveLength(32);
});

it('ends one other session, but not someone else\'s', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    seedSession('mine-1', $user);
    seedSession('theirs-1', $other);

    $this->actingAs($other);
    $theirId = $this->getJson('/api/v1/me/sessions')->json('data.0.id');

    $this->actingAs($user);
    $mineId = $this->getJson('/api/v1/me/sessions')->json('data.0.id');

    $this->deleteJson("/api/v1/me/sessions/{$theirId}")->assertNotFound();
    $this->deleteJson("/api/v1/me/sessions/{$mineId}")->assertNoContent();
    expect(DB::table('sessions')->pluck('id')->all())->toBe(['theirs-1']);
});

it('ends all other sessions and invalidates remember-me tokens', function (): void {
    $user = User::factory()->create(['remember_token' => 'old-token']);
    seedSession('a', $user);
    seedSession('b', $user);

    $this->actingAs($user)->deleteJson('/api/v1/me/sessions')->assertNoContent();

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and($user->fresh()?->getRememberToken())->not->toBe('old-token');
});

it('lists, reads and scopes notifications to their owner', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $user->notify(new InvitationAcceptedNotification('w1', 'Acme', 'Mina'));
    $other->notify(new InvitationAcceptedNotification('w2', 'Other', 'Zed'));
    $theirs = $other->notifications()->firstOrFail();

    $this->actingAs($user)->getJson('/api/v1/me/notifications')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.type', 'workspace.invitation_accepted')
        ->assertJsonPath('data.0.data.member_name', 'Mina')
        ->assertJsonPath('meta.unread_count', 1);

    $this->postJson("/api/v1/me/notifications/{$theirs->id}/read")->assertNotFound();
    $mine = $user->notifications()->firstOrFail();
    $this->postJson("/api/v1/me/notifications/{$mine->id}/read")->assertNoContent();
    $this->getJson('/api/v1/me/notifications')->assertJsonPath('meta.unread_count', 0);
    expect($theirs->fresh()?->read_at)->toBeNull();
});
