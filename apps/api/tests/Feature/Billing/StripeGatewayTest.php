<?php

declare(strict_types=1);

use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Subscription;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    config([
        'billing.gateway' => 'stripe',
        'billing.stripe.secret' => 'sk_test_example',
        'billing.stripe.webhook_secret' => 'whsec_test_example',
        'plans.plans.pro.stripe_prices' => ['month' => 'price_pro_month', 'year' => 'price_pro_year'],
        'plans.plans.agency.stripe_prices' => ['month' => 'price_agency_month', 'year' => null],
    ]);
    [$this->owner, $this->ws] = orgOwner(name: 'Northwind');
    $this->actingAs($this->owner);
});

it('creates a Stripe Checkout session tied to the workspace', function (): void {
    Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1', 'expires_at' => time() + 3600])]);

    $this->postJson("/api/v1/workspaces/{$this->ws->id}/billing/checkout", ['plan' => 'pro', 'interval' => 'month'])
        ->assertOk()->assertJsonPath('data.url', 'https://checkout.stripe.com/c/pay/cs_test_1');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && $request->hasHeader('Authorization', 'Bearer sk_test_example')
            && $request->hasHeader('Idempotency-Key')
            && $request['mode'] === 'subscription'
            && $request['line_items'][0]['price'] === 'price_pro_month'
            && $request['client_reference_id'] === $this->ws->id;
    });
    expect(CheckoutSession::query()->sole())->toMatchArray(['gateway' => 'stripe', 'gateway_session_id' => 'cs_test_1', 'status' => 'open']);
});

it('says so when a plan has no Stripe price yet', function (): void {
    Http::fake();
    $this->postJson("/api/v1/workspaces/{$this->ws->id}/billing/checkout", ['plan' => 'agency', 'interval' => 'year'])
        ->assertStatus(503)->assertJsonPath('error.code', 'billing.not_configured');
    Http::assertNothingSent();
});

it('verifies Stripe signatures and applies checkout, subscription and invoice events', function (): void {
    Http::fake(['api.stripe.com/*' => Http::response(['id' => 'cs_test_2', 'url' => 'https://checkout.stripe.com/x', 'expires_at' => time() + 3600])]);
    $this->postJson("/api/v1/workspaces/{$this->ws->id}/billing/checkout", ['plan' => 'pro', 'interval' => 'month'])->assertOk();

    $completed = ['id' => 'evt_1', 'type' => 'checkout.session.completed', 'created' => time(), 'data' => ['object' => [
        'id' => 'cs_test_2', 'customer' => 'cus_1', 'subscription' => 'sub_1', 'payment_status' => 'paid',
    ]]];
    stripeWebhook($this, $completed, secret: 'whsec_wrong')->assertStatus(400);
    stripeWebhook($this, $completed, timestamp: time() - 3600)->assertStatus(400);
    stripeWebhook($this, $completed)->assertOk()->assertJsonPath('outcome', 'applied');

    stripeWebhook($this, ['id' => 'evt_2', 'type' => 'customer.subscription.updated', 'created' => time() + 1, 'data' => ['object' => [
        'id' => 'sub_1', 'customer' => 'cus_1', 'status' => 'past_due', 'cancel_at_period_end' => false,
        'items' => ['data' => [['price' => ['id' => 'price_pro_year', 'recurring' => ['interval' => 'year']], 'current_period_start' => time(), 'current_period_end' => time() + 86400 * 365]]],
    ]]])->assertOk();

    expect(Subscription::query()->sole())->toMatchArray(['plan_key' => 'pro', 'interval' => 'year', 'status' => 'past_due', 'gateway_customer_id' => 'cus_1']);

    stripeWebhook($this, ['id' => 'evt_3', 'type' => 'invoice.payment_failed', 'created' => time() + 2, 'data' => ['object' => [
        'id' => 'in_1', 'number' => 'NW-0001', 'customer' => 'cus_1', 'parent' => ['subscription_details' => ['subscription' => 'sub_1']],
        'amount_due' => 49000, 'amount_paid' => 0, 'currency' => 'usd', 'hosted_invoice_url' => 'https://invoice.stripe.com/i/in_1',
    ]]])->assertOk();
    expect(Subscription::query()->sole()->status)->toBe('grace_period');

    stripeWebhook($this, ['id' => 'evt_4', 'type' => 'invoice.paid', 'created' => time() + 3, 'data' => ['object' => [
        'id' => 'in_1', 'number' => 'NW-0001', 'customer' => 'cus_1', 'subscription' => 'sub_1', 'amount_due' => 49000, 'amount_paid' => 49000, 'currency' => 'usd',
    ]]])->assertOk();
    expect(Subscription::query()->sole()->status)->toBe('active');
    $this->getJson("/api/v1/workspaces/{$this->ws->id}/billing/invoices")->assertOk()
        ->assertJsonPath('data.0.status', 'paid')->assertJsonPath('data.0.amount_paid', 49000)->assertJsonPath('data.0.simulated', false);

    stripeWebhook($this, ['id' => 'evt_5', 'type' => 'customer.created', 'created' => time(), 'data' => ['object' => []]])->assertOk()->assertJsonPath('outcome', 'ignored');
});

it('ignores a completed checkout it never started', function (): void {
    stripeWebhook($this, ['id' => 'evt_9', 'type' => 'checkout.session.completed', 'created' => time(), 'data' => ['object' => [
        'id' => 'cs_forged', 'customer' => 'cus_x', 'subscription' => 'sub_x', 'payment_status' => 'paid', 'client_reference_id' => $this->ws->id,
    ]]])->assertOk()->assertJsonPath('outcome', 'ignored');

    expect(Subscription::query()->count())->toBe(0);
});
