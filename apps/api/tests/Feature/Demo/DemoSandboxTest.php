<?php

declare(strict_types=1);

use App\Modules\Content\Domain\ContentItem;
use App\Modules\Demo\Application\DemoSandboxes;
use App\Modules\Demo\Domain\DemoSandbox;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Organization;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config(['demo.enabled' => true, 'demo.pow_difficulty' => 2, 'demo.turnstile.site_key' => null, 'demo.turnstile.secret' => null]);
});

/** Solves the proof-of-work the way the browser does. */
function solvedChallenge($test): array
{
    $challenge = $test->getJson('/api/v1/demo/challenge')->assertOk()->assertJsonPath('data.mode', 'pow')->json('data.challenge');
    $prefix = str_repeat('0', (int) config('demo.pow_difficulty'));
    for ($i = 0; ! str_starts_with(hash('sha256', $challenge.':'.$i), $prefix); $i++);

    return ['challenge' => $challenge, 'solution' => (string) $i];
}

function startDemo($test, array $extra = [])
{
    return $test->postJson('/api/v1/demo/sandboxes', array_merge(solvedChallenge($test), $extra));
}

it('makes a sandbox in one click and signs the visitor into it', function (): void {
    $id = startDemo($this)->assertCreated()->json('data.workspace_id');

    $sandbox = DemoSandbox::query()->where('workspace_id', $id)->firstOrFail();
    $this->assertAuthenticatedAs($sandbox->user);
    expect($sandbox->ready_at)->not->toBeNull()
        ->and($sandbox->expires_at->diffInHours(now()->addDay(), true))->toBeLessThan(1)
        ->and(ContentItem::query()->where('workspace_id', $id)->count())->toBe(9);
    $this->getJson("/api/v1/workspaces/{$id}")->assertOk()
        ->assertJsonPath('data.name', 'Dhaka Roasters')
        ->assertJsonPath('data.mfa_required', false)
        ->assertJsonPath('data.demo.expires_at', $sandbox->expires_at->toIso8601String());
});

it('fills the sandbox in Bangla for a visitor browsing in Bangla', function (): void {
    $id = startDemo($this, ['locale' => 'bn'])->assertCreated()->json('data.workspace_id');

    expect(ContentItem::query()->where('workspace_id', $id)->pluck('title'))->toContain('শীতের ব্লেন্ড এসে গেছে');
});

it('refuses a sandbox without a valid, unused proof of work', function (): void {
    $this->postJson('/api/v1/demo/sandboxes', [])->assertStatus(422)->assertJsonPath('error.code', 'demo.challenge_failed');
    $solved = solvedChallenge($this);
    $this->postJson('/api/v1/demo/sandboxes', ['challenge' => $solved['challenge'], 'solution' => 'wrong'])->assertStatus(422);
    $this->postJson('/api/v1/demo/sandboxes', ['challenge' => $solved['challenge'].'x', 'solution' => $solved['solution']])->assertStatus(422);

    $this->postJson('/api/v1/demo/sandboxes', $solved)->assertCreated();
    Auth::guard('web')->logout();
    // A solved challenge works once.
    $this->postJson('/api/v1/demo/sandboxes', $solved)->assertStatus(422);
});

it('checks Turnstile instead when both keys are set', function (): void {
    config(['demo.turnstile.site_key' => 'site-key', 'demo.turnstile.secret' => 'secret-key']);
    $this->getJson('/api/v1/demo/challenge')->assertOk()->assertJsonPath('data', ['mode' => 'turnstile', 'site_key' => 'site-key']);

    Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
    $this->postJson('/api/v1/demo/sandboxes', ['turnstile_token' => 'bad'])->assertStatus(422);
    $this->postJson('/api/v1/demo/sandboxes', ['turnstile_token' => 'good'])->assertCreated();

    Http::assertSent(fn ($request) => $request['secret'] === 'secret-key' && $request['response'] === 'good');
});

it('allows a few sandboxes per visitor per day', function (): void {
    config(['demo.per_ip_per_day' => 1]);
    app(DemoSandboxes::class)->create('127.0.0.1', 'en');

    startDemo($this)->assertStatus(429)->assertJsonPath('error.code', 'demo.limit_reached');
});

it('says the demo is busy when too many sandboxes are live', function (): void {
    config(['demo.max_live' => 1]);
    app(DemoSandboxes::class)->create('10.0.0.9', 'en');

    startDemo($this)->assertStatus(503)->assertJsonPath('error.code', 'demo.busy');
});

it('never replaces a signed-in person with a demo visitor', function (): void {
    [$owner] = orgOwner();

    $this->actingAs($owner)->postJson('/api/v1/demo/sandboxes', solvedChallenge($this))->assertStatus(409);
});

it('keeps the demo away from money, other people and real providers', function (): void {
    $id = startDemo($this)->assertCreated()->json('data.workspace_id');
    $base = "/api/v1/workspaces/{$id}";

    foreach ([
        ['POST', "{$base}/billing/checkout", ['plan' => 'agency', 'interval' => 'month']],
        ['POST', "{$base}/invitations", ['email' => 'friend@example.com', 'role_keys' => ['editor']]],
        ['PUT', "{$base}/ai/keys/anthropic", ['api_key' => 'sk-test']],
        ['POST', "{$base}/advertising/accounts/connect", ['provider' => 'meta']],
        ['PUT', '/api/v1/auth/user/password', ['current_password' => 'x', 'password' => 'y', 'password_confirmation' => 'y']],
        ['PATCH', '/api/v1/me', ['name' => 'Someone']],
    ] as [$method, $url, $body]) {
        $this->json($method, $url, $body)->assertStatus(403)->assertJsonPath('error.code', 'demo.not_available');
    }
});

it('lets the visitor use the simulated network and AI, and nothing else', function (): void {
    $id = startDemo($this)->assertCreated()->json('data.workspace_id');

    $providers = array_column($this->getJson("/api/v1/workspaces/{$id}/integrations/providers")->assertOk()->json('data'), 'key');
    expect($providers)->toContain('test_network');
    expect(array_column($this->getJson("/api/v1/workspaces/{$id}/ai/providers")->assertOk()->json('data'), 'key'))->toBe(['simulated']);
});

it('keeps simulated providers away from real workspaces in production', function (): void {
    config(['connectors.test_network_enabled' => false, 'ai.providers.simulated.enabled' => false, 'secrets.local_key' => base64_encode(random_bytes(32))]);
    app()->detectEnvironment(fn () => 'production');
    // Production turns CSRF checks on; this test is about the providers, not the session.
    $this->withoutMiddleware(ValidateCsrfToken::class);
    try {
        [$owner, $ws] = orgOwner(twoFactor: true);
        $this->actingAs($owner);
        $base = "/api/v1/workspaces/{$ws->id}";

        expect(array_column($this->getJson("{$base}/integrations/providers")->assertOk()->json('data'), 'key'))->not->toContain('test_network');
        $this->postJson("{$base}/integrations/test_network/authorize")->assertStatus(404);
        expect(array_column($this->getJson("{$base}/ai/providers")->assertOk()->json('data'), 'key'))->not->toContain('simulated');

        // The same production rules still let a demo sandbox use them.
        $demo = app(DemoSandboxes::class)->create('10.1.1.1', 'en');
        $this->actingAs($demo->user);
        $this->postJson("/api/v1/workspaces/{$demo->workspace_id}/integrations/test_network/authorize")->assertOk();
        expect(array_column($this->getJson("/api/v1/workspaces/{$demo->workspace_id}/ai/providers")->assertOk()->json('data'), 'key'))->toBe(['simulated']);
    } finally {
        app()->detectEnvironment(fn () => 'testing');
    }
});

it('reports the checklist from what the visitor actually did', function (): void {
    $id = startDemo($this)->assertCreated()->json('data.workspace_id');
    $progress = fn () => collect($this->getJson("/api/v1/workspaces/{$id}/demo/progress")->assertOk()->json('data.tasks'))->pluck('done', 'key')->all();

    expect($progress())->toBe(['draft_ai' => false, 'schedule' => false, 'approve' => false, 'reply' => false]);
    // A visitor acts after the page has loaded, never in the same second the sandbox became ready.
    $this->travel(5)->seconds();

    $conversation = $this->getJson("/api/v1/workspaces/{$id}/inbox?status=open")->assertOk()->json('data.0.id');
    $this->postJson("/api/v1/workspaces/{$id}/inbox/{$conversation}/reply", ['body' => 'Yes, at both cafés!'])->assertSuccessful();

    expect($progress()['reply'])->toBeTrue();
});

it('answers "not a demo" for the checklist of a real workspace', function (): void {
    [$owner, $ws] = orgOwner();

    $this->actingAs($owner)->getJson("/api/v1/workspaces/{$ws->id}/demo/progress")->assertStatus(409);
});

it('deletes expired sandboxes with everything in them', function (): void {
    $sandbox = app(DemoSandboxes::class)->create('10.2.2.2', 'en');
    [$workspaceId, $userId] = [$sandbox->workspace_id, $sandbox->user_id];
    $organizationId = Workspace::query()->findOrFail($workspaceId)->organization_id;
    [, $real] = orgOwner();

    $this->travel(25)->hours();
    $this->artisan('demo:prune')->assertSuccessful();

    expect(Workspace::query()->find($workspaceId))->toBeNull()
        ->and(User::query()->find($userId))->toBeNull()
        ->and(Organization::query()->find($organizationId))->toBeNull()
        ->and(ContentItem::query()->where('workspace_id', $workspaceId)->count())->toBe(0)
        ->and(DemoSandbox::query()->count())->toBe(0)
        ->and(Workspace::query()->find($real->id))->not->toBeNull();
});
