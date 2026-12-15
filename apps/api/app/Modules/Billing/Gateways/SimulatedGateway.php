<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Application\BillingWebhooks;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Invoice;
use App\Modules\Billing\Domain\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * A stand-in payment provider for local development and tests. Nothing is charged. It behaves like
 * a real gateway from AutoCanvas's point of view: its outcomes arrive only as signed webhook events,
 * which go through the same verification and processing as Stripe's.
 */
final class SimulatedGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'simulated';
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function createCheckout(CheckoutSession $session, CheckoutDetails $details): CheckoutResult
    {
        $base = rtrim((string) config('app.web_url'), '/');

        return new CheckoutResult('sim_cs_'.strtolower(Str::ulid()->toBase32()), "{$base}/billing/checkout/{$session->id}", CarbonImmutable::now()->addHour());
    }

    /** The "provider side" of a checkout: the person paid (or the card was declined). */
    public function completeCheckout(CheckoutSession $session, bool $paid): void
    {
        if (! $paid) {
            return; // a declined card leaves the session open, as at a real provider
        }
        $customer = 'sim_cus_'.substr(hash('sha256', $session->workspace_id), 0, 16);
        if ($session->kind === 'credits') {
            $this->send('checkout.completed', ['session_id' => $session->gateway_session_id, 'customer_id' => $customer, 'subscription_id' => null, 'paid' => true]);

            return;
        }
        $subscriptionId = 'sim_sub_'.strtolower(Str::ulid()->toBase32());
        $this->send('checkout.completed', ['session_id' => $session->gateway_session_id, 'customer_id' => $customer, 'subscription_id' => $subscriptionId, 'paid' => true]);
        [$start, $end] = $this->period((string) $session->interval);
        $this->send('subscription.updated', [
            'subscription_id' => $subscriptionId, 'customer_id' => $customer, 'status' => 'active', 'plan_key' => $session->plan_key,
            'interval' => $session->interval, 'current_period_start' => $start->getTimestamp(), 'current_period_end' => $end->getTimestamp(), 'cancel_at_period_end' => false,
        ]);
        $this->invoice($subscriptionId, $customer, (string) $session->plan_key, (string) $session->interval, $start, $end, true);
    }

    /**
     * Ends the current period: either the renewal is paid, or the payment fails. Like a real
     * provider, a successful retry pays the invoice that failed rather than issuing a new one.
     */
    public function renew(Subscription $subscription, bool $paid): void
    {
        $unpaid = Invoice::query()->where('workspace_id', $subscription->workspace_id)->where('gateway', 'simulated')->where('status', 'open')->latest('issued_at')->first();
        $start = $unpaid?->period_start?->toImmutable() ?? CarbonImmutable::now();
        $end = $unpaid?->period_end?->toImmutable() ?? ($subscription->interval === 'year' ? $start->addYear() : $start->addMonth());
        if ($paid) {
            $this->send('subscription.updated', $this->state($subscription, ['status' => 'active', 'current_period_start' => $start->getTimestamp(), 'current_period_end' => $end->getTimestamp()]));
        }
        if ($paid && $unpaid !== null) {
            $this->send('invoice.paid', [
                'invoice_id' => $unpaid->gateway_invoice_id, 'number' => $unpaid->number, 'customer_id' => $subscription->gateway_customer_id,
                'subscription_id' => $subscription->gateway_subscription_id, 'amount_due' => $unpaid->amount_due, 'amount_paid' => $unpaid->amount_due,
                'currency' => $unpaid->currency, 'hosted_url' => null, 'description' => $unpaid->description,
                'period_start' => $start->getTimestamp(), 'period_end' => $end->getTimestamp(),
            ]);

            return;
        }
        $this->invoice((string) $subscription->gateway_subscription_id, (string) $subscription->gateway_customer_id, $subscription->plan_key, $subscription->interval, $start, $end, $paid);
    }

    /** At the end of a cancelled period the provider deletes the subscription. */
    public function end(Subscription $subscription): void
    {
        $this->send('subscription.deleted', $this->state($subscription, ['status' => 'canceled']));
    }

    public function changePlan(Subscription $subscription, string $planKey, string $interval): void
    {
        $this->send('subscription.updated', $this->state($subscription, ['plan_key' => $planKey, 'interval' => $interval, 'cancel_at_period_end' => false]));
    }

    public function cancel(Subscription $subscription): void
    {
        $this->send('subscription.updated', $this->state($subscription, ['cancel_at_period_end' => true]));
    }

    public function resume(Subscription $subscription): void
    {
        $this->send('subscription.updated', $this->state($subscription, ['cancel_at_period_end' => false]));
    }

    public function portalUrl(Subscription $subscription, string $returnUrl): ?string
    {
        return null;
    }

    public function parseWebhook(string $payload, array $headers): GatewayEvent
    {
        if (! hash_equals(self::sign($payload), $headers['x-simulated-signature'] ?? '')) {
            throw new WebhookRejected('Signature does not match.');
        }
        $event = json_decode($payload, true);
        if (! is_array($event) || ! is_string($event['id'] ?? null) || ! is_string($event['type'] ?? null) || ! is_array($event['data'] ?? null)) {
            throw new WebhookRejected('Malformed event.');
        }

        return new GatewayEvent($event['id'], $event['type'], CarbonImmutable::createFromTimestamp((int) ($event['created'] ?? time()), 'UTC'), $event['data']);
    }

    public static function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, hash_hmac('sha256', 'billing-simulated-gateway', (string) config('app.key')));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function state(Subscription $s, array $changes): array
    {
        return $changes + [
            'subscription_id' => $s->gateway_subscription_id, 'customer_id' => $s->gateway_customer_id, 'status' => match ($s->status) {
                'trialing' => 'trialing', 'past_due', 'grace_period' => 'past_due', 'suspended' => 'unpaid', default => 'active',
            },
            'plan_key' => $s->plan_key, 'interval' => $s->interval,
            'current_period_start' => $s->current_period_start?->getTimestamp(), 'current_period_end' => $s->current_period_end?->getTimestamp(),
            'cancel_at_period_end' => $s->cancel_at_period_end,
        ];
    }

    private function invoice(string $subscriptionId, string $customer, string $planKey, string $interval, CarbonImmutable $start, CarbonImmutable $end, bool $paid): void
    {
        $plan = Entitlements::planConfig($planKey);
        $amount = $plan['prices'][$interval === 'year' ? 'year' : 'month'];
        $this->send($paid ? 'invoice.paid' : 'invoice.payment_failed', [
            'invoice_id' => 'sim_in_'.strtolower(Str::ulid()->toBase32()), 'number' => 'SIM-'.strtoupper(Str::random(6)), 'customer_id' => $customer, 'subscription_id' => $subscriptionId,
            'amount_due' => $amount, 'amount_paid' => $paid ? $amount : 0, 'currency' => (string) config('plans.currency'),
            'hosted_url' => null, 'description' => "{$plan['name']} plan (simulated, nothing was charged)",
            'period_start' => $start->getTimestamp(), 'period_end' => $end->getTimestamp(),
        ]);
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function period(string $interval): array
    {
        $start = CarbonImmutable::now();

        return [$start, $interval === 'year' ? $start->addYear() : $start->addMonth()];
    }

    /** @param array<string, mixed> $data */
    private function send(string $type, array $data): void
    {
        $payload = (string) json_encode(['id' => 'sim_evt_'.strtolower(Str::ulid()->toBase32()), 'type' => $type, 'created' => time(), 'data' => $data]);
        app(BillingWebhooks::class)->handle('simulated', $payload, ['x-simulated-signature' => self::sign($payload)]);
    }
}
