<?php

declare(strict_types=1);

use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Billing\Domain\BillingEvent;
use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Invoice;
use App\Modules\Billing\Domain\Subscription;
use App\Modules\Billing\Gateways\SimulatedGateway;
use App\Modules\Billing\Notifications\BillingNotification;
use App\Modules\SocialConnections\Domain\SocialAccount;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    config(['billing.gateway' => 'simulated']);
    [$this->owner, $this->ws] = orgOwner(name: 'Northwind');
    $this->base = "/api/v1/workspaces/{$this->ws->id}/billing";
    $this->actingAs($this->owner);
});

it('starts every workspace on the free plan and shows each limit with its usage', function (): void {
    createBrand($this, $this->ws, 'One');
    $data = $this->getJson($this->base)->assertOk()->json('data');

    expect($data['plan'])->toBe(['key' => 'free', 'name' => 'Free'])
        ->and($data['subscription'])->toBeNull()
        ->and($data['can_manage'])->toBeTrue()
        ->and($data['gateway'])->toBe(['key' => 'simulated', 'simulated' => true])
        ->and(collect($data['entitlements'])->firstWhere('key', 'brands'))->toBe(['key' => 'brands', 'label' => 'Brands', 'limit' => 3, 'used' => 1])
        ->and(collect($data['entitlements'])->pluck('key'))->not->toContain('client_workspaces')
        ->and($data['credits'])->toMatchArray(['balance' => 2500, 'monthly_allowance' => 2500, 'allowance_left' => 2500, 'purchased' => 0]);

    $plans = $this->getJson("{$this->base}/plans")->assertOk()->json('data');
    expect(collect($plans['plans'])->pluck('key')->all())->toBe(['free', 'creator', 'pro', 'agency'])
        ->and(collect($plans['plans'])->every(fn (array $p): bool => $p['placeholder'] === true))->toBeTrue()
        ->and(collect($plans['plans'])->firstWhere('current', true)['key'])->toBe('free');
});

it('explains a reached limit instead of exceeding it', function (): void {
    foreach (['One', 'Two', 'Three'] as $name) {
        createBrand($this, $this->ws, $name);
    }

    $this->postJson("/api/v1/workspaces/{$this->ws->id}/brands", ['name' => 'Four'])
        ->assertStatus(402)
        ->assertJsonPath('error.code', 'plan.limit_reached')
        ->assertJsonPath('error.details', ['entitlement' => 'brands', 'limit' => 3, 'used' => 3, 'plan' => 'free'])
        ->assertJsonPath('error.message', 'The Free plan includes 3 brands (Brands), and this workspace has 3. Archive a brand or upgrade the plan to add another.');
});

it('counts pending invitations as seats', function (): void {
    foreach (range(1, 4) as $n) {
        $this->postJson("/api/v1/workspaces/{$this->ws->id}/invitations", ['email' => "p{$n}@example.com", 'role_key' => 'viewer'])->assertCreated();
    }

    $this->postJson("/api/v1/workspaces/{$this->ws->id}/invitations", ['email' => 'p5@example.com', 'role_key' => 'viewer'])
        ->assertStatus(402)->assertJsonPath('error.details.entitlement', 'seats');
});

it('keeps accounts beyond the limit but marks them unusable', function (): void {
    config(['plans.plans.free.entitlements.social_accounts' => 1]);
    connectTestNetwork($this, $this->owner, $this->ws);

    expect(SocialAccount::query()->where('workspace_id', $this->ws->id)->pluck('status')->sort()->values()->all())->toBe(['active', 'over_limit']);
    $this->postJson("/api/v1/workspaces/{$this->ws->id}/integrations/test_network/authorize")->assertStatus(402)->assertJsonPath('error.details.entitlement', 'social_accounts');
});

it('limits scheduled posts per month, counting a rescheduled post once', function (): void {
    config(['plans.plans.free.entitlements.posts_per_month' => 1]);
    $s = publishingSetup($this);
    $schedule = fn (array $content) => $this->postJson("/api/v1/workspaces/{$s['ws']->id}/content/{$content['id']}/schedule", [
        'version_id' => $content['current_version']['id'], 'scheduled_local' => now()->addMinutes(30)->format('Y-m-d\TH:i'), 'timezone' => 'UTC',
    ]);
    $first = approvedContent($this, $s);

    $schedule($first)->assertOk();
    $schedule($first)->assertOk(); // rescheduling replaces its own slot
    $schedule(approvedContent($this, $s, ['title' => 'Second']))
        ->assertStatus(402)->assertJsonPath('error.details', ['entitlement' => 'posts_per_month', 'limit' => 1, 'used' => 1, 'plan' => 'free']);
});
it('subscribes only when the gateway confirms payment, then applies the plan', function (): void {
    $url = $this->postJson("{$this->base}/checkout", ['plan' => 'pro', 'interval' => 'month'])->assertOk()->json('data.url');
    expect($url)->toContain('/billing/checkout/');
    // Returning from checkout proves nothing; the plan is unchanged until the gateway says so.
    expect($this->getJson($this->base)->json('data.plan.key'))->toBe('free');

    $session = basename((string) parse_url($url, PHP_URL_PATH));
    $this->getJson("{$this->base}/simulated/checkout/{$session}")->assertOk()->assertJsonPath('data.amount', 4900)->assertJsonPath('data.description', 'Pro plan, billed monthly');
    $this->postJson("{$this->base}/simulated/checkout/{$session}/complete", ['outcome' => 'decline'])->assertOk()->assertJsonPath('data.status', 'open');
    expect($this->getJson($this->base)->json('data.plan.key'))->toBe('free');

    $this->postJson("{$this->base}/simulated/checkout/{$session}/complete", ['outcome' => 'pay'])->assertOk()->assertJsonPath('data.status', 'completed');
    $data = $this->getJson($this->base)->json('data');

    expect($data['plan']['key'])->toBe('pro')
        ->and($data['subscription'])->toMatchArray(['status' => 'active', 'plan_key' => 'pro', 'interval' => 'month', 'cancel_at_period_end' => false])
        ->and($data['credits']['monthly_allowance'])->toBe(40000)
        ->and($data['credits']['balance'])->toBe(40000) // topped up from 2,500 for the rest of the month
        ->and(Invoice::query()->where('workspace_id', $this->ws->id)->sole())->toMatchArray(['status' => 'paid', 'amount_due' => 4900, 'amount_paid' => 4900, 'currency' => 'USD'])
        ->and($this->getJson("{$this->base}/invoices")->json('data.0.simulated'))->toBeTrue();
    $this->postJson("{$this->base}/simulated/checkout/{$session}/complete", ['outcome' => 'pay'])->assertStatus(409);
    $this->postJson("{$this->base}/checkout", ['plan' => 'creator', 'interval' => 'month'])->assertStatus(409)->assertJsonPath('error.code', 'billing.already_subscribed');
    expect(collect($this->getJson("/api/v1/workspaces/{$this->ws->id}/audit-events")->json('data'))->pluck('action'))->toContain('billing.checkout_started', 'billing.subscribed');
});

it('rejects unsigned or tampered webhooks and applies each event once', function (): void {
    $this->call('POST', '/api/v1/billing/webhooks/simulated', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"id":"evt_1","type":"checkout.completed","data":{}}')->assertStatus(400);
    expect(BillingEvent::query()->count())->toBe(0);

    $url = $this->postJson("{$this->base}/credits/checkout", ['pack' => 'credits-10k'])->assertOk()->json('data.url');
    $session = CheckoutSession::query()->findOrFail(basename((string) parse_url($url, PHP_URL_PATH)));
    $payload = (string) json_encode(['id' => 'sim_evt_dup', 'type' => 'checkout.completed', 'created' => time(), 'data' => ['session_id' => $session->gateway_session_id, 'paid' => true]]);
    $send = fn (string $body, string $sig) => $this->call('POST', '/api/v1/billing/webhooks/simulated', [], [], [], ['HTTP_X_SIMULATED_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body);

    $send(str_replace('true', 'false', $payload), SimulatedGateway::sign($payload))->assertStatus(400);
    $send($payload, SimulatedGateway::sign($payload))->assertOk()->assertJsonPath('outcome', 'applied');
    $send($payload, SimulatedGateway::sign($payload))->assertOk()->assertJsonPath('outcome', 'duplicate');

    expect(app(CreditLedger::class)->purchasedBalance($this->ws))->toBe(10000)
        ->and(BillingEvent::query()->where('event_id', 'sim_evt_dup')->count())->toBe(1);
});

it('uses the monthly allowance first; purchased credits never expire', function (): void {
    $ledger = app(CreditLedger::class);
    $ledger->ensureMonthlyAllowance($this->ws);
    $ledger->purchase($this->ws, 10000, 'purchase:test', 'Bought 10,000 AI credits');
    $ledger->reserve($this->ws, 3000, 'job-1');
    $ledger->settle($this->ws, 'job-1', 3000, 3000);

    // 2,500 allowance used first, then 500 of the purchased credits.
    expect($ledger->allowanceLeft($this->ws))->toBe(0)->and($ledger->purchasedBalance($this->ws))->toBe(9500);

    $this->travel(1)->months();
    $ledger->ensureMonthlyAllowance($this->ws);
    expect($ledger->balance($this->ws))->toBe(9500 + 2500)->and($ledger->purchasedBalance($this->ws))->toBe(9500);

    $this->travel(1)->months(); // a month without use: only the unused allowance expires
    $ledger->ensureMonthlyAllowance($this->ws);
    expect($ledger->balance($this->ws))->toBe(9500 + 2500);
});

it('keeps the plan through a grace period after a failed payment, then suspends it', function (): void {
    checkoutAndPay($this, $this->ws, 'pro');
    $this->postJson("{$this->base}/simulated/renew", ['outcome' => 'failed'])->assertOk()
        ->assertJsonPath('data.plan.key', 'pro')->assertJsonPath('data.subscription.status', 'grace_period');
    Notification::assertSentTo($this->owner, BillingNotification::class);
    expect(Invoice::query()->where('status', 'open')->count())->toBe(1);

    $this->travel(8)->days();
    $this->artisan('billing:tick')->assertSuccessful();
    $data = $this->getJson($this->base)->json('data');
    expect($data['subscription']['status'])->toBe('suspended')->and($data['plan']['key'])->toBe('free');

    // Paying later brings it back.
    $this->travelBack();
    $sub = Subscription::query()->where('workspace_id', $this->ws->id)->sole();
    $sub->forceFill(['status' => 'past_due'])->save();
    $this->postJson("{$this->base}/simulated/renew", ['outcome' => 'paid'])->assertOk()->assertJsonPath('data.subscription.status', 'active');
    // The retry paid the invoice that failed instead of issuing another.
    expect(Invoice::query()->where('workspace_id', $this->ws->id)->pluck('status')->sort()->values()->all())->toBe(['paid', 'paid']);
});

it('cancels at the end of the paid period, and can be resumed before then', function (): void {
    checkoutAndPay($this, $this->ws, 'creator', 'year');
    $this->postJson("{$this->base}/subscription/cancel")->assertOk()
        ->assertJsonPath('data.subscription.cancel_at_period_end', true)->assertJsonPath('data.plan.key', 'creator');
    $this->postJson("{$this->base}/subscription/resume")->assertOk()->assertJsonPath('data.subscription.cancel_at_period_end', false);
    $this->postJson("{$this->base}/subscription/cancel")->assertOk();

    $this->travel(13)->months();
    $this->artisan('billing:tick')->assertSuccessful();
    $data = $this->getJson($this->base)->json('data');
    expect($data['subscription']['status'])->toBe('expired')->and($data['plan']['key'])->toBe('free');
    expect(collect($this->getJson("/api/v1/workspaces/{$this->ws->id}/audit-events")->json('data'))->pluck('action'))->toContain('billing.cancel_requested', 'billing.subscription_ended');
});

it('changes plans through the gateway and ignores events that arrive out of order', function (): void {
    checkoutAndPay($this, $this->ws, 'creator');
    $this->postJson("{$this->base}/subscription/change", ['plan' => 'pro', 'interval' => 'month'])->assertOk()->assertJsonPath('data.plan.key', 'pro');
    $this->postJson("{$this->base}/subscription/change", ['plan' => 'pro', 'interval' => 'month'])->assertStatus(409);
    $this->postJson("{$this->base}/subscription/change", ['plan' => 'free', 'interval' => 'month'])->assertStatus(422);

    $sub = Subscription::query()->where('workspace_id', $this->ws->id)->sole();
    $old = (string) json_encode(['id' => 'sim_evt_old', 'type' => 'subscription.updated', 'created' => time() - 3600, 'data' => ['subscription_id' => $sub->gateway_subscription_id, 'status' => 'active', 'plan_key' => 'creator']]);
    $this->call('POST', '/api/v1/billing/webhooks/simulated', [], [], [], ['HTTP_X_SIMULATED_SIGNATURE' => SimulatedGateway::sign($old), 'CONTENT_TYPE' => 'application/json'], $old)
        ->assertOk()->assertJsonPath('outcome', 'stale');
    expect($sub->refresh()->plan_key)->toBe('pro');
});

it('leaves money matters to billing managers, and client workspaces to their agency', function (): void {
    $admin = addMember($this->ws, ['admin'], twoFactor: true);
    $this->actingAs($admin)->getJson($this->base)->assertOk()->assertJsonPath('data.can_manage', false);
    $this->actingAs($admin)->postJson("{$this->base}/checkout", ['plan' => 'pro', 'interval' => 'month'])->assertForbidden();
    $this->actingAs($admin)->getJson("{$this->base}/invoices")->assertForbidden();

    subscribe($this->ws, 'agency');
    $client = $this->actingAs($this->owner)->postJson("/api/v1/workspaces/{$this->ws->id}/clients", ['name' => 'Client Co', 'limits' => ['seats' => 3, 'brands' => 2, 'social_accounts' => 4, 'monthly_ai_credits' => 5000]])->assertCreated()->json('data.id');
    $this->postJson("/api/v1/workspaces/{$client}/billing/checkout", ['plan' => 'pro', 'interval' => 'month'])->assertStatus(409)->assertJsonPath('error.code', 'billing.managed_by_agency');
    $this->getJson("/api/v1/workspaces/{$client}/billing")->assertOk()
        ->assertJsonPath('data.managed_by.name', 'Northwind')->assertJsonPath('data.can_manage', false)->assertJsonPath('data.plan.key', 'client');
});

it('turns the simulated gateway off when a real one is configured', function (): void {
    $session = checkoutAndPay($this, $this->ws, 'pro', 'month', 'decline');
    config(['billing.gateway' => 'stripe']);

    $this->getJson("{$this->base}/simulated/checkout/{$session}")->assertNotFound();
    $payload = '{"id":"x","type":"ignored","created":1,"data":{}}';
    $this->call('POST', '/api/v1/billing/webhooks/simulated', [], [], [], ['HTTP_X_SIMULATED_SIGNATURE' => SimulatedGateway::sign($payload), 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(400);
});

it('only lets a workspace see its own billing', function (): void {
    [$other, $otherWs] = orgOwner(name: 'Other');
    $this->actingAs($other)->getJson($this->base)->assertNotFound();
    $this->actingAs($other)->getJson("/api/v1/workspaces/{$otherWs->id}/billing")->assertOk()->assertJsonPath('data.plan.key', 'free');
});
