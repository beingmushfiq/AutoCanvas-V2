<?php

declare(strict_types=1);

use App\Modules\Ai\Domain\AiProviderKey;
use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\Billing\Domain\CreditLedgerEntry;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
    enableOpenAiForTests();
    [$this->owner, $this->ws] = orgOwner();
    $this->actingAs($this->owner);
    $this->brand = approvedBrand($this, $this->ws);
    $this->base = "/api/v1/workspaces/{$this->ws->id}/ai";
});

it('stores a key encrypted, tests it, and never returns it', function (): void {
    Http::fake(['api.openai.com/v1/models' => Http::response(['data' => []])]);

    $response = $this->putJson("{$this->base}/keys/openai", ['api_key' => 'sk-secret-abcdef123456'])->assertOk();

    $openai = collect($response->json('data'))->firstWhere('key', 'openai');
    expect($openai['byok']['key'])->toMatchArray(['hint' => '…3456', 'status' => 'valid'])
        ->and($response->getContent())->not->toContain('sk-secret')
        ->and(AiProviderKey::query()->sole()->encrypted_key)->not->toContain('sk-secret')
        ->and(json_encode(AuditEvent::query()->get()))->not->toContain('sk-secret');
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer sk-secret-abcdef123456'));
});

it('uses the workspace key in auto mode and records usage without charging credits', function (): void {
    Http::fake([
        'api.openai.com/v1/models' => Http::response(['data' => []]),
        'api.openai.com/v1/chat/completions' => Http::response([
            'model' => 'test-model',
            'choices' => [['message' => ['content' => "First post\n---\nSecond post"], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 120],
        ]),
    ]);
    $this->putJson("{$this->base}/keys/openai", ['api_key' => 'sk-secret-abcdef123456'])->assertOk();

    $job = $this->postJson("{$this->base}/generations", [
        'task_type' => 'copy', 'brand_id' => $this->brand, 'instructions' => 'Two posts', 'provider' => 'openai', 'billing_mode' => 'auto', 'variants' => 2,
    ])->assertStatus(202)->json('data');
    $done = $this->getJson("{$this->base}/generations/{$job['id']}")->json('data');

    expect($done['billing_route'])->toBe('byok')
        ->and($done['charged_credits'])->toBe(0)
        ->and(collect($done['outputs'])->pluck('text')->all())->toBe(['First post', 'Second post'])
        ->and($done['usage'])->toMatchArray(['input_tokens' => 900, 'output_tokens' => 120, 'cost_usd_micros' => 2760]);
    $usage = CreditLedgerEntry::query()->where('entry_type', 'usage')->sole();
    expect($usage->credits)->toBe(0)->and($usage->billing_route)->toBe('byok');
    expect(CreditLedgerEntry::query()->whereIn('entry_type', ['reservation', 'charge'])->count())->toBe(0);
});

it('never switches to credits when the chosen route is unavailable', function (): void {
    $this->postJson("{$this->base}/generations", [
        'task_type' => 'copy', 'brand_id' => $this->brand, 'instructions' => 'Hello', 'provider' => 'openai', 'billing_mode' => 'byok',
    ])->assertStatus(422)->assertJsonPath('error.code', 'ai.no_workspace_key');

    $this->postJson("{$this->base}/generations", [
        'task_type' => 'copy', 'brand_id' => $this->brand, 'instructions' => 'Hello', 'provider' => 'openai', 'billing_mode' => 'auto',
    ])->assertStatus(422)->assertJsonPath('error.code', 'ai.managed_unavailable');
});

it('marks a rejected key invalid and fails the run without charging', function (): void {
    Http::fake([
        'api.openai.com/v1/models' => Http::response(['data' => []]),
        'api.openai.com/v1/chat/completions' => Http::response(['error' => ['message' => 'bad key']], 401),
    ]);
    $this->putJson("{$this->base}/keys/openai", ['api_key' => 'sk-secret-abcdef123456'])->assertOk();

    $job = $this->postJson("{$this->base}/generations", [
        'task_type' => 'copy', 'brand_id' => $this->brand, 'instructions' => 'Hello', 'provider' => 'openai', 'billing_mode' => 'byok',
    ])->json('data');

    expect($this->getJson("{$this->base}/generations/{$job['id']}")->json('data.error.code'))->toBe('ai.provider_auth')
        ->and(AiProviderKey::query()->sole()->status)->toBe('invalid');
});

it('rotates and deletes keys, with an audit trail', function (): void {
    Http::fake(['api.openai.com/v1/models' => Http::sequence()->push(['data' => []])->push(['error' => []], 401)]);
    $this->putJson("{$this->base}/keys/openai", ['api_key' => 'sk-first-aaaaaaaa1111'])->assertOk();
    $this->putJson("{$this->base}/keys/openai", ['api_key' => 'sk-second-bbbbbbb2222'])->assertOk();

    expect(AiProviderKey::query()->sole())->key_hint->toBe('…2222')->status->toBe('invalid');
    $this->putJson("{$this->base}/keys/simulated", ['api_key' => 'whatever-1234567'])->assertStatus(422);
    $this->deleteJson("{$this->base}/keys/openai")->assertNoContent();
    expect(AiProviderKey::query()->count())->toBe(0)
        ->and(AuditEvent::query()->whereIn('action', ['ai.key_added', 'ai.key_rotated', 'ai.key_deleted'])->count())->toBe(3);
});
