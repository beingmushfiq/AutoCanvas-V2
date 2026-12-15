<?php

declare(strict_types=1);

use App\Modules\Agency\Application\TxtResolver;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    config(['billing.gateway' => 'simulated']);
    [$this->owner, $this->agency] = orgOwner(name: 'Bright Agency');
    $this->base = "/api/v1/workspaces/{$this->agency->id}";
    $this->limits = ['seats' => 3, 'brands' => 2, 'social_accounts' => 4, 'monthly_ai_credits' => 20000];
    $this->actingAs($this->owner);
});

it('needs a plan with client workspaces', function (): void {
    $this->postJson("{$this->base}/clients", ['name' => 'Client Co', 'limits' => $this->limits])
        ->assertStatus(402)->assertJsonPath('error.details.entitlement', 'client_workspaces');
});

it('creates client workspaces with explicit limits the client actually gets', function (): void {
    subscribe($this->agency, 'agency');
    $client = $this->postJson("{$this->base}/clients", ['name' => 'Client Co', 'limits' => $this->limits])->assertCreated()->json('data');
    $ws = Workspace::query()->findOrFail($client['id']);

    expect($ws->type->value)->toBe('client')->and($ws->parent_workspace_id)->toBe($this->agency->id)
        ->and($client['usage']['brands'])->toBe(['limit' => 2, 'used' => 0]);
    $this->getJson("/api/v1/workspaces/{$ws->id}")->assertOk()
        ->assertJsonPath('data.agency.name', 'Bright Agency')->assertJsonPath('data.plan', ['key' => 'client', 'name' => 'client workspace']);
    expect(app(CreditLedger::class)->monthlyAllowance($ws))->toBe(20000);

    createBrand($this, $ws, 'One');
    createBrand($this, $ws, 'Two');
    $this->postJson("/api/v1/workspaces/{$ws->id}/brands", ['name' => 'Three'])->assertStatus(402)->assertJsonPath('error.details.limit', 2);

    $this->getJson("{$this->base}/clients")->assertOk()
        ->assertJsonPath('data.allowed', 10)->assertJsonPath('data.ai_credits', ['limit' => 100000, 'allotted' => 20000])
        ->assertJsonPath('data.clients.0.usage.brands.used', 2);
    expect(collect($this->getJson("{$this->base}/audit-events")->json('data'))->pluck('action'))->toContain('agency.client_created');
});

it('keeps allotments within the plan: per-client caps and the shared credit total', function (): void {
    subscribe($this->agency, 'agency');
    $this->postJson("{$this->base}/clients", ['name' => 'Too big', 'limits' => ['seats' => 99] + $this->limits])
        ->assertStatus(422)->assertJsonPath('error.details.fields', ['limits.seats' => ['Your plan allows up to 10 per client.']]);
    $this->postJson("{$this->base}/clients", ['name' => 'No seats', 'limits' => ['seats' => 0] + $this->limits])->assertStatus(422);

    foreach (['A', 'B'] as $name) {
        $this->postJson("{$this->base}/clients", ['name' => $name, 'limits' => ['monthly_ai_credits' => 50000] + $this->limits])->assertCreated();
    }
    $this->postJson("{$this->base}/clients", ['name' => 'C', 'limits' => ['monthly_ai_credits' => 1] + $this->limits])
        ->assertStatus(402)->assertJsonPath('error.details.entitlement', 'client_ai_credits');

    $a = Workspace::query()->where('name', 'A')->sole();
    $this->patchJson("{$this->base}/clients/{$a->id}", ['limits' => ['monthly_ai_credits' => 40000] + $this->limits])->assertOk()->assertJsonPath('data.usage.monthly_ai_credits.limit', 40000);
    $this->postJson("{$this->base}/clients", ['name' => 'C', 'limits' => ['monthly_ai_credits' => 10000] + $this->limits])->assertCreated();
});

it('releases a client intact onto its own free plan', function (): void {
    subscribe($this->agency, 'agency');
    $id = $this->postJson("{$this->base}/clients", ['name' => 'Client Co', 'limits' => $this->limits])->json('data.id');
    createBrand($this, Workspace::query()->findOrFail($id), 'Kept brand');

    $this->postJson("{$this->base}/clients/{$id}/release")->assertOk();
    $ws = Workspace::query()->findOrFail($id);
    expect($ws->parent_workspace_id)->toBeNull()->and($ws->type->value)->toBe('organization')->and($ws->organization_id)->not->toBe($this->agency->organization_id);
    $this->getJson("/api/v1/workspaces/{$id}")->assertJsonPath('data.plan.key', 'free')->assertJsonPath('data.agency', null);
    $this->getJson("/api/v1/workspaces/{$id}/brands")->assertJsonPath('data.0.name', 'Kept brand');
    $this->getJson("{$this->base}/clients")->assertJsonCount(0, 'data.clients');
});

it('falls clients back to the free plan when the agency plan lapses, and blocks downgrades that would strand them', function (): void {
    $sub = subscribe($this->agency, 'agency');
    $id = $this->postJson("{$this->base}/clients", ['name' => 'Client Co', 'limits' => $this->limits])->json('data.id');

    $this->postJson("{$this->base}/billing/subscription/change", ['plan' => 'pro', 'interval' => 'month'])
        ->assertStatus(422)->assertJsonPath('error.code', 'billing.downgrade_blocked');

    $sub->forceFill(['status' => 'suspended'])->save();
    expect(app(CreditLedger::class)->monthlyAllowance(Workspace::query()->findOrFail($id)))->toBe(2500);
});

it('shows the agency\'s white-label branding in its client workspaces', function (): void {
    $this->putJson("{$this->base}/white-label", ['brand_name' => 'Bright'])->assertStatus(402)->assertJsonPath('error.details.entitlement', 'white_label');
    subscribe($this->agency, 'agency');

    $this->putJson("{$this->base}/white-label", ['accent_color' => '#ffd700'])->assertStatus(422)->assertJsonPath('error.code', 'white_label.low_contrast');
    $logo = MediaAsset::query()->forceCreate(['workspace_id' => $this->agency->id, 'storage_key' => 'a/logo', 'filename' => 'logo.png', 'declared_mime' => 'image/png', 'mime_type' => 'image/png', 'size_bytes' => 10, 'status' => 'ready'])->id;
    [, $other] = orgOwner(name: 'Other');
    $foreign = MediaAsset::query()->forceCreate(['workspace_id' => $other->id, 'storage_key' => 'o/logo', 'filename' => 'x.png', 'declared_mime' => 'image/png', 'mime_type' => 'image/png', 'size_bytes' => 10, 'status' => 'ready'])->id;
    $this->putJson("{$this->base}/white-label", ['logo_asset_id' => $foreign])->assertStatus(422)->assertJsonPath('error.code', 'white_label.invalid_logo');

    $this->putJson("{$this->base}/white-label", ['brand_name' => 'Bright Studio', 'accent_color' => '#1F4FD8', 'logo_asset_id' => $logo, 'support_email' => 'help@bright.example'])
        ->assertOk()->assertJsonPath('data.accent_color', '#1f4fd8')->assertJsonPath('data.entitled', true);

    $client = $this->postJson("{$this->base}/clients", ['name' => 'Client Co', 'limits' => $this->limits])->json('data.id');
    $branding = $this->getJson("/api/v1/workspaces/{$client}")->assertOk()->json('data.branding');
    expect($branding)->toMatchArray(['name' => 'Bright Studio', 'accent_color' => '#1f4fd8', 'support_email' => 'help@bright.example', 'domain' => null, 'source' => 'agency'])
        ->and($branding['logo_url'])->toBeString();

    [$stranger, $strangerWs] = orgOwner(name: 'Stranger');
    $this->actingAs($stranger)->getJson("/api/v1/workspaces/{$strangerWs->id}")->assertJsonPath('data.branding', null);
});

it('verifies a custom domain by its DNS TXT record', function (): void {
    subscribe($this->agency, 'agency');
    $dns = new FakeTxtResolver;
    app()->instance(TxtResolver::class, $dns);

    $this->putJson("{$this->base}/white-label/domain", ['domain' => 'not a domain'])->assertStatus(422);
    $domain = $this->putJson("{$this->base}/white-label/domain", ['domain' => 'https://App.Bright.example/'])->assertOk()->json('data.domain');
    expect($domain)->toMatchArray(['name' => 'app.bright.example', 'status' => 'pending', 'record_name' => '_autocanvas-verify.app.bright.example']);

    $this->postJson("{$this->base}/white-label/domain/verify")->assertOk()->assertJsonPath('data.domain.status', 'failed');
    $dns->records['_autocanvas-verify.app.bright.example'] = ['unrelated', $domain['record_value']];
    $this->postJson("{$this->base}/white-label/domain/verify")->assertOk()->assertJsonPath('data.domain.status', 'verified');

    [$rival, $rivalWs] = orgOwner(name: 'Rival');
    subscribe($rivalWs, 'agency');
    $this->actingAs($rival)->putJson("/api/v1/workspaces/{$rivalWs->id}/white-label/domain", ['domain' => 'app.bright.example'])
        ->assertStatus(409)->assertJsonPath('error.code', 'white_label.domain_taken');

    $this->actingAs($this->owner)->deleteJson("{$this->base}/white-label/domain")->assertOk()->assertJsonPath('data.domain', null);
    expect(collect($this->getJson("{$this->base}/audit-events")->json('data'))->pluck('action'))->toContain('white_label.domain_verified', 'white_label.domain_removed');
});

it('lets only people who manage the workspace handle clients and branding', function (): void {
    subscribe($this->agency, 'agency');
    $editor = addMember($this->agency, ['editor']);
    $this->actingAs($editor)->getJson("{$this->base}/clients")->assertForbidden();
    $this->actingAs($editor)->putJson("{$this->base}/white-label", ['brand_name' => 'X'])->assertForbidden();
});
