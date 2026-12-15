<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Application\Entitlements;
use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Subscription;
use App\Shared\Http\Errors\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Stripe Checkout + Billing over its REST API. Payments, cards, tax (when enabled) and invoices stay
 * at Stripe; we keep the outcome from signed webhooks. Webhook signatures follow Stripe's scheme:
 * HMAC-SHA256 over "{timestamp}.{payload}" with the endpoint secret, within a 5-minute tolerance.
 */
final class StripeGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'stripe';
    }

    public function isSimulated(): bool
    {
        return false;
    }

    public function createCheckout(CheckoutSession $session, CheckoutDetails $details): CheckoutResult
    {
        if ($details->priceId === null) {
            throw new ApiException('billing.not_configured', 'Checkout for this option isn\'t set up yet. Add its Stripe price to the configuration.', 503);
        }
        $params = [
            'mode' => $session->kind === 'credits' ? 'payment' : 'subscription',
            'line_items' => [['price' => $details->priceId, 'quantity' => 1]],
            'success_url' => $details->successUrl,
            'cancel_url' => $details->cancelUrl,
            'client_reference_id' => $session->workspace_id,
            'metadata' => ['workspace_id' => $session->workspace_id, 'checkout_id' => $session->id, 'kind' => $session->kind],
            'automatic_tax' => ['enabled' => config('billing.stripe.automatic_tax') ? 'true' : 'false'],
        ];
        if ($session->kind === 'subscription') {
            $params['subscription_data'] = ['metadata' => ['workspace_id' => $session->workspace_id]];
        }
        if ($details->customerId !== null) {
            $params['customer'] = $details->customerId;
        } elseif ($details->customerEmail !== null) {
            $params['customer_email'] = $details->customerEmail;
        }
        $data = $this->call('post', '/v1/checkout/sessions', $params, "checkout-{$session->id}");
        $expires = isset($data['expires_at']) && is_numeric($data['expires_at']) ? CarbonImmutable::createFromTimestamp((int) $data['expires_at'], 'UTC') : null;

        return new CheckoutResult((string) ($data['id'] ?? ''), (string) ($data['url'] ?? ''), $expires);
    }

    public function changePlan(Subscription $subscription, string $planKey, string $interval): void
    {
        $price = Entitlements::planConfig($planKey)['stripe_prices'][$interval === 'year' ? 'year' : 'month'];
        if ($price === null) {
            throw new ApiException('billing.not_configured', 'This plan isn\'t set up in Stripe yet.', 503);
        }
        $current = $this->call('get', "/v1/subscriptions/{$subscription->gateway_subscription_id}");
        $itemId = $current['items']['data'][0]['id'] ?? null;
        $this->call('post', "/v1/subscriptions/{$subscription->gateway_subscription_id}", [
            'items' => [['id' => $itemId, 'price' => $price]],
            'proration_behavior' => 'create_prorations',
            'cancel_at_period_end' => 'false',
        ], "change-{$subscription->id}-{$planKey}-{$interval}-".now()->format('YmdHi'));
    }

    public function cancel(Subscription $subscription): void
    {
        $this->call('post', "/v1/subscriptions/{$subscription->gateway_subscription_id}", ['cancel_at_period_end' => 'true']);
    }

    public function resume(Subscription $subscription): void
    {
        $this->call('post', "/v1/subscriptions/{$subscription->gateway_subscription_id}", ['cancel_at_period_end' => 'false']);
    }

    public function portalUrl(Subscription $subscription, string $returnUrl): ?string
    {
        if ($subscription->gateway_customer_id === null) {
            return null;
        }
        $data = $this->call('post', '/v1/billing_portal/sessions', ['customer' => $subscription->gateway_customer_id, 'return_url' => $returnUrl]);

        return is_string($data['url'] ?? null) ? $data['url'] : null;
    }

    public function parseWebhook(string $payload, array $headers): GatewayEvent
    {
        $secret = (string) config('billing.stripe.webhook_secret');
        if ($secret === '') {
            throw new WebhookRejected('Stripe webhooks are not configured.');
        }
        $parts = [];
        foreach (explode(',', $headers['stripe-signature'] ?? '') as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$k][] = $v;
        }
        $timestamp = (int) ($parts['t'][0] ?? 0);
        if ($timestamp === 0 || abs(time() - $timestamp) > (int) config('billing.stripe.webhook_tolerance_seconds')) {
            throw new WebhookRejected('Signature timestamp missing or outside the tolerance.');
        }
        $expected = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);
        $valid = array_filter($parts['v1'] ?? [], fn (string $sig): bool => hash_equals($expected, $sig));
        if ($valid === []) {
            throw new WebhookRejected('Signature does not match.');
        }

        $event = json_decode($payload, true);
        if (! is_array($event) || ! is_string($event['id'] ?? null) || ! is_string($event['type'] ?? null)) {
            throw new WebhookRejected('Malformed event.');
        }
        $object = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
        $at = CarbonImmutable::createFromTimestamp((int) ($event['created'] ?? time()), 'UTC');

        $translated = $this->translate($event['type'], $object);

        return new GatewayEvent($event['id'], $translated['type'], $at, $translated['data']);
    }

    /**
     * @param  array<string, mixed>  $o
     * @return array{type: string, data: array<string, mixed>}
     */
    private function translate(string $type, array $o): array
    {
        $item = $o['items']['data'][0] ?? [];
        $item = is_array($item) ? $item : [];

        return match ($type) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => ['type' => 'checkout.completed', 'data' => [
                'session_id' => $o['id'] ?? null, 'customer_id' => $o['customer'] ?? null, 'subscription_id' => $o['subscription'] ?? null,
                'paid' => in_array($o['payment_status'] ?? null, ['paid', 'no_payment_required'], true),
            ]],
            'customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted' => [
                'type' => $type === 'customer.subscription.deleted' ? 'subscription.deleted' : 'subscription.updated',
                'data' => [
                    'subscription_id' => $o['id'] ?? null, 'customer_id' => $o['customer'] ?? null, 'status' => $o['status'] ?? null,
                    'price_id' => $item['price']['id'] ?? null, 'interval' => $item['price']['recurring']['interval'] ?? null,
                    'current_period_start' => $o['current_period_start'] ?? $item['current_period_start'] ?? null,
                    'current_period_end' => $o['current_period_end'] ?? $item['current_period_end'] ?? null,
                    'cancel_at_period_end' => (bool) ($o['cancel_at_period_end'] ?? false), 'trial_end' => $o['trial_end'] ?? null,
                ],
            ],
            'invoice.paid', 'invoice.payment_failed' => ['type' => $type, 'data' => [
                'invoice_id' => $o['id'] ?? null, 'number' => $o['number'] ?? null, 'customer_id' => $o['customer'] ?? null,
                'subscription_id' => $o['subscription'] ?? $o['parent']['subscription_details']['subscription'] ?? null,
                'amount_due' => $o['amount_due'] ?? 0, 'amount_paid' => $o['amount_paid'] ?? 0, 'currency' => strtoupper((string) ($o['currency'] ?? 'usd')),
                'hosted_url' => $o['hosted_invoice_url'] ?? null, 'description' => $o['description'] ?? null,
                'period_start' => $o['lines']['data'][0]['period']['start'] ?? $o['period_start'] ?? null,
                'period_end' => $o['lines']['data'][0]['period']['end'] ?? $o['period_end'] ?? null,
            ]],
            default => ['type' => 'ignored', 'data' => ['stripe_type' => $type]],
        };
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $params = [], ?string $idempotencyKey = null): array
    {
        $secret = (string) config('billing.stripe.secret');
        if ($secret === '') {
            throw new ApiException('billing.not_configured', 'Stripe isn\'t configured on this server.', 503);
        }
        $request = $this->client($secret, $idempotencyKey);
        $url = rtrim((string) config('billing.stripe.api_base'), '/').$path;
        $response = $method === 'get' ? $request->get($url) : $request->post($url, $params);
        $json = $response->json();
        if ($response->failed() || ! is_array($json)) {
            $message = is_array($json) && is_string($json['error']['message'] ?? null) ? $json['error']['message'] : 'Stripe didn\'t accept the request.';
            throw new ApiException('billing.gateway_error', "The payment provider returned an error: {$message}", 502);
        }

        return $json;
    }

    private function client(string $secret, ?string $idempotencyKey): PendingRequest
    {
        $request = Http::asForm()->withToken($secret)->timeout(20)->retry(2, 500, throw: false);

        return $idempotencyKey !== null ? $request->withHeaders(['Idempotency-Key' => $idempotencyKey]) : $request;
    }
}
