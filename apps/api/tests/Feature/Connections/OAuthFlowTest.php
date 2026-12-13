<?php

declare(strict_types=1);

use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\SocialConnections\Domain\OAuthCredential;
use App\Modules\SocialConnections\Domain\OAuthState;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\Tenancy\Domain\Role;

beforeEach(function (): void {
    [$this->owner, $this->ws] = orgOwner();
});

it('lists the test network as available and real networks honestly as needing app review', function (): void {
    $catalog = collect($this->actingAs($this->owner)->getJson("/api/v1/workspaces/{$this->ws->id}/integrations/providers")->assertOk()->json('data'))->keyBy('key');

    expect($catalog['test_network']['availability'])->toBe('available')
        ->and($catalog['test_network']['is_test'])->toBeTrue()
        ->and($catalog['test_network']['scopes'][0])->toHaveKeys(['scope', 'reason'])
        ->and($catalog['facebook']['availability'])->toBe('app_review_required')
        ->and($catalog['facebook']['unavailable_reason'])->toContain('approved developer app');
});

it('starts authorization with single-use hashed state and PKCE', function (): void {
    $url = $this->actingAs($this->owner)->postJson("/api/v1/workspaces/{$this->ws->id}/integrations/test_network/authorize")->assertOk()->json('authorization_url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

    expect($q['code_challenge_method'])->toBe('S256')
        ->and($q['redirect_uri'])->toBe('http://localhost:5173/api/v1/oauth/test_network/callback');
    $record = OAuthState::query()->sole();
    expect($record->state_hash)->toBe(hash('sha256', $q['state']))->not->toBe($q['state'])
        ->and($record->getRawOriginal('code_verifier'))->toStartWith('local-v1:');
});

it('refuses to start without connection.manage, for unknown providers and foreign brands', function (): void {
    $editor = addMember($this->ws, ['editor']);
    [, $other] = orgOwner(name: 'Other');
    $foreignBrand = createBrand($this->actingAs($other->memberships()->first()->user), $other)['id'];
    $base = "/api/v1/workspaces/{$this->ws->id}/integrations";

    $this->actingAs($editor)->postJson("{$base}/test_network/authorize")->assertForbidden()->assertJsonPath('error.details.permission', 'connection.manage');
    $this->actingAs($this->owner)->postJson("{$base}/facebook/authorize")->assertNotFound()->assertJsonPath('error.code', 'connection.provider_unavailable');
    $this->actingAs($this->owner)->postJson("{$base}/test_network/authorize", ['brand_id' => $foreignBrand])->assertStatus(422);
});

it('connects, stores encrypted tokens, discovers accounts and capabilities', function (): void {
    $brand = createBrand($this->actingAs($this->owner), $this->ws)['id'];
    $flow = connectTestNetwork($this, $this->owner, $this->ws, 'full', $brand);

    $flow['response']->assertRedirect("http://localhost:5173/settings?tab=connections&connected=test_network&workspace={$this->ws->id}");
    $connection = connectionOf($this->ws);
    expect($connection->status)->toBe('active')->and($connection->scopes)->toContain('posts.write');

    $credential = OAuthCredential::query()->sole();
    expect($credential->getRawOriginal('encrypted_access_token'))->toStartWith('local-v1:')->not->toContain('tnat.');

    $json = $this->getJson("/api/v1/workspaces/{$this->ws->id}/connections")->assertOk();
    expect($json->getContent())->not->toContain('tnat.')->not->toContain('tnrt.')->not->toContain('encrypted');
    $accounts = collect($json->json('data.0.accounts'))->keyBy('display_name');
    expect($accounts)->toHaveCount(2)
        ->and($accounts['Test Business Page']['brand_id'])->toBe($brand);
    $caps = collect($accounts['Test Business Page']['capabilities'])->keyBy('key');
    expect($caps['content.publish.image']['status'])->toBe('available')
        ->and($caps['content.publish.video']['status'])->toBe('approval_required');
    expect(AuditEvent::query()->where('action', 'connection.authorized')->exists())->toBeTrue();
});

it('records what each limited grant cannot do, with a reason', function (string $scenario, string $key, string $status): void {
    connectTestNetwork($this, $this->owner, $this->ws, $scenario);

    $caps = collect(SocialAccount::query()->firstOrFail()->capabilities)->keyBy('capability_key');
    expect($caps[$key]->status)->toBe($status)->and($caps[$key]->reason)->not->toBeEmpty();
})->with([
    'publishing not allowed' => ['limited', 'content.publish.image', 'scope_missing'],
    'personal profile' => ['personal', 'content.publish.text', 'account_ineligible'],
]);

it('rejects replayed, foreign and expired state', function (): void {
    $flow = connectTestNetwork($this, $this->owner, $this->ws);
    $replay = $this->get('/api/v1/oauth/test_network/callback?'.http_build_query(['state' => $flow['state'], 'code' => $flow['code']]));
    $replay->assertRedirect("http://localhost:5173/settings?tab=connections&connection_error=invalid_state&workspace={$this->ws->id}");

    // A state started by one user can't be completed by another.
    $url = $this->actingAs($this->owner)->postJson("/api/v1/workspaces/{$this->ws->id}/integrations/test_network/authorize")->json('authorization_url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $intruder = addMember($this->ws, ['admin'], twoFactor: true);
    expect($this->actingAs($intruder)->get('/api/v1/oauth/test_network/callback?'.http_build_query(['state' => $q['state'], 'code' => "tn.full.{$q['code_challenge']}"]))->headers->get('Location'))
        ->toContain('connection_error=invalid_state');

    $this->travel(11)->minutes();
    expect($this->actingAs($this->owner)->get('/api/v1/oauth/test_network/callback?'.http_build_query(['state' => $q['state'], 'code' => "tn.full.{$q['code_challenge']}"]))->headers->get('Location'))
        ->toContain('connection_error=invalid_state');
});

it('fails the exchange when PKCE does not match', function (): void {
    $url = $this->actingAs($this->owner)->postJson("/api/v1/workspaces/{$this->ws->id}/integrations/test_network/authorize")->json('authorization_url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

    $location = $this->get('/api/v1/oauth/test_network/callback?'.http_build_query(['state' => $q['state'], 'code' => 'tn.full.attacker-challenge']))->headers->get('Location');
    expect($location)->toContain('connection_error=exchange_failed');
    expect(OAuthCredential::query()->count())->toBe(0);
});

it('handles a denied consent without connecting anything', function (): void {
    $url = $this->actingAs($this->owner)->postJson("/api/v1/workspaces/{$this->ws->id}/integrations/test_network/authorize")->json('authorization_url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

    expect($this->get('/api/v1/oauth/test_network/callback?'.http_build_query(['state' => $q['state'], 'error' => 'access_denied']))->headers->get('Location'))
        ->toContain('connection_error=access_denied');
    expect(OAuthCredential::query()->count())->toBe(0);
});

it('re-checks permission at the callback', function (): void {
    $admin = addMember($this->ws, ['admin'], twoFactor: true);
    $url = $this->actingAs($admin)->postJson("/api/v1/workspaces/{$this->ws->id}/integrations/test_network/authorize")->json('authorization_url');
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    membershipOf($admin, $this->ws)->roles()->sync([Role::query()->where('key', 'viewer')->value('id')]);

    expect($this->actingAs($admin)->get('/api/v1/oauth/test_network/callback?'.http_build_query(['state' => $q['state'], 'code' => "tn.full.{$q['code_challenge']}"]))->headers->get('Location'))
        ->toContain('connection_error=forbidden');
});

it('sends a signed-out browser to sign in', function (): void {
    $this->get('/api/v1/oauth/test_network/callback?state=x&code=y')
        ->assertRedirect('http://localhost:5173/sign-in?next='.urlencode('/settings?tab=connections'));
});

it('updates the same connection when the same identity reconnects', function (): void {
    connectTestNetwork($this, $this->owner, $this->ws);
    connectTestNetwork($this, $this->owner, $this->ws);

    expect(SocialConnection::query()->count())->toBe(1);
    expect(AuditEvent::query()->where('action', 'connection.reauthorized')->exists())->toBeTrue();
});
