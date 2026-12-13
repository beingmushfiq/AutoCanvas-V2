<?php

declare(strict_types=1);

use App\Modules\SocialConnections\Application\CapabilityGuard;
use App\Modules\SocialConnections\Application\CredentialManager;
use App\Modules\SocialConnections\Application\LocalSecretVault;
use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\SocialConnections\Domain\OAuthCredential;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Jobs\RefreshConnectionToken;
use App\Modules\SocialConnections\Notifications\ConnectionNeedsReauthorization;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    [$this->owner, $this->ws] = orgOwner();
});

it('allows available capabilities and refuses everything else with a reason', function (): void {
    connectTestNetwork($this, $this->owner, $this->ws);
    $account = SocialAccount::query()->where('display_name', 'Test Business Page')->firstOrFail();
    $guard = app(CapabilityGuard::class);

    $guard->ensure($account, 'content.publish.image');

    try {
        $guard->ensure($account, 'content.publish.video');
        $this->fail('Expected capability.unavailable');
    } catch (ApiException $e) {
        expect($e->errorCode)->toBe('capability.unavailable')->and($e->status)->toBe(409)
            ->and($e->details)->toBe(['capability' => 'content.publish.video', 'status' => 'approval_required']);
    }

    $this->travel(25)->hours(); // stale capability data is not trusted
    expect(fn () => $guard->ensure($account->fresh(), 'content.publish.image'))->toThrow(ApiException::class);
});

it('refreshes tokens ahead of expiry', function (): void {
    connectTestNetwork($this, $this->owner, $this->ws);
    $connection = connectionOf($this->ws);
    $before = OAuthCredential::query()->sole()->getRawOriginal('encrypted_access_token');

    $this->travel(50)->minutes();
    app(CredentialManager::class)->accessToken($connection);

    expect(OAuthCredential::query()->sole()->getRawOriginal('encrypted_access_token'))->not->toBe($before)
        ->and($connection->fresh()?->token_expires_at?->isAfter(now()->addMinutes(55)))->toBeTrue();
});

it('marks the connection for reauthorization when refresh is refused, and tells the person who connected it', function (): void {
    Notification::fake();
    connectTestNetwork($this, $this->owner, $this->ws, 'expiring');
    $connection = connectionOf($this->ws);

    $this->actingAs($this->owner)->postJson("/api/v1/workspaces/{$this->ws->id}/connections/{$connection->id}/refresh")
        ->assertStatus(409)->assertJsonPath('error.code', 'connection.needs_reauthorization');

    expect($connection->fresh()?->status)->toBe('needs_reauthorization');
    expect(SocialAccount::query()->firstOrFail()->capabilities->pluck('status')->unique()->all())->toBe(['unknown']);
    Notification::assertSentTo($this->owner, ConnectionNeedsReauthorization::class);
});

it('queues refreshes for tokens that expire soon', function (): void {
    connectTestNetwork($this, $this->owner, $this->ws, 'expiring');
    Queue::fake();

    $this->artisan('connections:refresh-expiring')->assertSuccessful();

    Queue::assertPushed(RefreshConnectionToken::class, fn ($job) => $job->connectionId === connectionOf($this->ws)->id);
});

it('disconnects: deletes credentials, retires accounts and audits', function (): void {
    connectTestNetwork($this, $this->owner, $this->ws);
    $connection = connectionOf($this->ws);

    $this->deleteJson("/api/v1/workspaces/{$this->ws->id}/connections/{$connection->id}")->assertNoContent();

    expect(OAuthCredential::query()->count())->toBe(0)
        ->and($connection->fresh()?->status)->toBe('revoked')
        ->and(SocialAccount::query()->pluck('status')->unique()->all())->toBe(['disconnected']);
    $this->getJson("/api/v1/workspaces/{$this->ws->id}/connections")->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/workspaces/{$this->ws->id}/social-accounts")->assertJsonCount(0, 'data');
});

it('assigns accounts to brands of the same workspace only', function (): void {
    connectTestNetwork($this, $this->owner, $this->ws);
    $account = SocialAccount::query()->firstOrFail();
    $brand = createBrand($this, $this->ws)['id'];
    [, $other] = orgOwner(name: 'Other');
    $foreign = createBrand($this->actingAs($other->memberships()->first()->user), $other)['id'];
    $this->actingAs($this->owner);

    $this->patchJson("/api/v1/workspaces/{$this->ws->id}/social-accounts/{$account->id}", ['brand_id' => $brand])->assertOk()->assertJsonPath('data.brand_id', $brand);
    $this->getJson("/api/v1/workspaces/{$this->ws->id}/social-accounts?brand_id={$brand}")->assertJsonCount(1, 'data');
    $this->patchJson("/api/v1/workspaces/{$this->ws->id}/social-accounts/{$account->id}", ['brand_id' => $foreign])->assertStatus(422);
});

it('encrypts secrets with a key separate from APP_KEY and detects tampering', function (): void {
    $vault = app(SecretVault::class);
    $cipher = $vault->encrypt('secret-token');

    expect($vault->decrypt($cipher))->toBe('secret-token')->and($cipher)->not->toContain('secret-token');
    expect(fn () => Crypt::decryptString(substr($cipher, strlen('local-v1:'))))->toThrow(Exception::class);
    expect(fn () => $vault->decrypt($cipher.'x'))->toThrow(Exception::class);
    expect(fn () => $vault->decrypt('other-v9:'.substr($cipher, 9)))->toThrow(RuntimeException::class);
    expect(fn () => new LocalSecretVault(null, 'v1', 'base64:'.base64_encode(random_bytes(32)), production: true))->toThrow(RuntimeException::class);
});
