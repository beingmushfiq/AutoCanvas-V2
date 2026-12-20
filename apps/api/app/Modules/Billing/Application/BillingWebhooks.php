<?php

declare(strict_types=1);

namespace App\Modules\Billing\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Domain\BillingEvent;
use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Invoice;
use App\Modules\Billing\Domain\Subscription;
use App\Modules\Billing\Gateways\GatewayEvent;
use App\Modules\Billing\Gateways\GatewayManager;
use App\Modules\Billing\Gateways\WebhookRejected;
use App\Modules\Billing\Notifications\BillingNotification;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Applies verified payment-gateway events (BILLING.md §6). Each event is stored once; a repeat is
 * answered without effect, an older state change than one already applied is ignored, and only
 * checkout sessions AutoCanvas itself started can grant anything.
 */
final class BillingWebhooks
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly CreditLedger $ledger,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @param  array<string, string>  $headers  lower-cased
     * @return string applied | ignored | stale | duplicate
     *
     * @throws WebhookRejected
     */
    public function handle(string $gatewayKey, string $payload, array $headers): string
    {
        if ($gatewayKey === 'simulated' && config('billing.gateway') !== 'simulated') {
            throw new WebhookRejected('The simulated gateway is turned off.');
        }
        $event = $this->gateways->for($gatewayKey)->parseWebhook($payload, $headers);

        $record = BillingEvent::query()->where('gateway', $gatewayKey)->where('event_id', $event->id)->first();
        if ($record !== null && $record->outcome !== 'failed') {
            return 'duplicate';
        }
        if ($record === null) {
            try {
                $record = BillingEvent::query()->create([
                    'gateway' => $gatewayKey, 'event_id' => $event->id, 'type' => $event->type, 'payload' => $event->data, 'occurred_at' => $event->occurredAt,
                ]);
            } catch (UniqueConstraintViolationException) {
                return 'duplicate';
            }
        }

        try {
            [$outcome, $workspaceId] = DB::transaction(fn (): array => $this->apply($gatewayKey, $event));
            $record->forceFill(['outcome' => $outcome, 'workspace_id' => $workspaceId, 'error' => null, 'processed_at' => now()])->save();

            return $outcome;
        } catch (Throwable $e) {
            // Kept as failed so the gateway's retry can process it again.
            $record->forceFill(['outcome' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500), 'processed_at' => now()])->save();
            throw $e;
        }
    }

    /** @return array{string, string|null} outcome and workspace */
    private function apply(string $gateway, GatewayEvent $event): array
    {
        return match ($event->type) {
            'checkout.completed' => $this->checkoutCompleted($gateway, $event),
            'subscription.updated' => $this->subscriptionUpdated($gateway, $event),
            'subscription.deleted' => $this->subscriptionDeleted($gateway, $event),
            'invoice.paid', 'invoice.payment_failed' => $this->invoice($gateway, $event),
            default => ['ignored', null],
        };
    }

    /** @return array{string, string|null} */
    private function checkoutCompleted(string $gateway, GatewayEvent $event): array
    {
        $session = CheckoutSession::query()->where('gateway', $gateway)->where('gateway_session_id', $event->string('session_id'))->lockForUpdate()->first();
        if ($session === null || $session->status === 'completed' || ($event->data['paid'] ?? false) !== true) {
            return ['ignored', $session?->workspace_id];
        }
        $workspace = Workspace::query()->findOrFail($session->workspace_id);
        $session->forceFill(['status' => 'completed', 'completed_at' => now()])->save();

        if ($session->kind === 'credits') {
            $pack = (array) config("plans.credit_packs.{$session->pack_key}");
            $credits = (int) ($pack['credits'] ?? 0);
            $this->ledger->purchase($workspace, $credits, "purchase:{$session->id}", 'Bought '.(string) ($pack['name'] ?? "{$credits} credits"));
            $this->audit->record('billing.credits_purchased', $workspace, $session, ['pack' => $session->pack_key, 'credits' => $credits, 'gateway' => $gateway]);

            return ['applied', $workspace->id];
        }

        $subscription = Subscription::query()->firstOrNew(['workspace_id' => $workspace->id]);
        $fresh = ! $subscription->exists || $subscription->gateway_subscription_id !== $event->string('subscription_id');
        $subscription->forceFill([
            'plan_key' => (string) $session->plan_key, 'interval' => (string) $session->interval, 'gateway' => $gateway,
            'gateway_customer_id' => $event->string('customer_id') ?? $subscription->gateway_customer_id,
            'gateway_subscription_id' => $event->string('subscription_id'),
            // Payment was collected, so the plan applies now; later events refine the details.
            'status' => $fresh ? 'active' : $subscription->status,
            'grace_ends_at' => null, 'ended_at' => null, 'cancel_at_period_end' => false,
        ])->save();
        $this->ledger->topUpAllowance($workspace);
        $this->audit->record('billing.subscribed', $workspace, $subscription, ['plan' => $session->plan_key, 'interval' => $session->interval, 'gateway' => $gateway]);

        return ['applied', $workspace->id];
    }

    /** @return array{string, string|null} */
    private function subscriptionUpdated(string $gateway, GatewayEvent $event): array
    {
        $subscription = $this->findSubscription($gateway, $event);
        if ($subscription === null) {
            return ['ignored', null];
        }
        if ($subscription->last_event_at !== null && $event->occurredAt->lt($subscription->last_event_at)) {
            return ['stale', $subscription->workspace_id];
        }
        $before = ['plan' => $subscription->plan_key, 'status' => $subscription->status];
        $status = match ($event->string('status')) {
            'trialing' => 'trialing',
            'active' => 'active',
            'past_due' => $subscription->status === 'grace_period' ? 'grace_period' : 'past_due',
            'unpaid', 'paused' => 'suspended',
            'canceled' => 'cancelled',
            'incomplete' => 'incomplete',
            'incomplete_expired' => 'expired',
            default => $subscription->status,
        };
        $plan = $event->string('plan_key') ?? $this->planForPrice($event->string('price_id')) ?? $subscription->plan_key;
        $subscription->forceFill([
            'status' => $status, 'plan_key' => $plan,
            'interval' => in_array($event->string('interval'), ['month', 'year'], true) ? $event->string('interval') : $subscription->interval,
            'current_period_start' => $event->time('current_period_start') ?? $subscription->current_period_start,
            'current_period_end' => $event->time('current_period_end') ?? $subscription->current_period_end,
            'trial_ends_at' => $event->time('trial_end'),
            'cancel_at_period_end' => (bool) ($event->data['cancel_at_period_end'] ?? false),
            'grace_ends_at' => $status === 'grace_period' ? $subscription->grace_ends_at : null,
            'last_event_at' => $event->occurredAt,
        ])->save();

        $workspace = $subscription->workspace;
        if ($subscription->isLive()) {
            $this->ledger->topUpAllowance($workspace);
        }
        if ($before !== ['plan' => $plan, 'status' => $status]) {
            $this->audit->record('billing.subscription_changed', $workspace, $subscription, ['from' => $before, 'to' => ['plan' => $plan, 'status' => $status]]);
        }

        return ['applied', $workspace->id];
    }

    /** @return array{string, string|null} */
    private function subscriptionDeleted(string $gateway, GatewayEvent $event): array
    {
        $subscription = $this->findSubscription($gateway, $event);
        if ($subscription === null) {
            return ['ignored', null];
        }
        $subscription->forceFill([
            'status' => $subscription->cancel_at_period_end ? 'expired' : 'cancelled',
            'ended_at' => now(), 'grace_ends_at' => null, 'last_event_at' => $event->occurredAt,
        ])->save();
        $this->audit->record('billing.subscription_ended', $subscription->workspace, $subscription, ['status' => $subscription->status]);

        return ['applied', $subscription->workspace_id];
    }

    /** @return array{string, string|null} */
    private function invoice(string $gateway, GatewayEvent $event): array
    {
        $subscription = $this->findSubscription($gateway, $event)
            ?? Subscription::query()->where('gateway', $gateway)->whereNotNull('gateway_customer_id')->where('gateway_customer_id', $event->string('customer_id'))->first();
        if ($subscription === null || $event->string('invoice_id') === null) {
            return ['ignored', null];
        }
        $paid = $event->type === 'invoice.paid';
        $invoice = Invoice::query()->firstOrNew(['gateway_invoice_id' => $event->string('invoice_id')]);
        $invoice->forceFill(['issued_at' => $invoice->exists ? $invoice->issued_at : $event->occurredAt])->forceFill([
            'workspace_id' => $subscription->workspace_id, 'gateway' => $gateway, 'number' => $event->string('number'),
            'status' => $paid ? 'paid' : 'open', 'amount_due' => (int) $event->int('amount_due'), 'amount_paid' => (int) $event->int('amount_paid'),
            'currency' => strtoupper($event->string('currency') ?? 'USD'), 'description' => $event->string('description'), 'hosted_url' => $event->string('hosted_url'),
            'period_start' => $event->time('period_start'), 'period_end' => $event->time('period_end'),
            'paid_at' => $paid ? $event->occurredAt : null,
        ])->save();
        $workspace = $subscription->workspace;

        if ($paid && in_array($subscription->status, ['past_due', 'grace_period', 'suspended'], true)) {
            $subscription->forceFill(['status' => 'active', 'grace_ends_at' => null])->save();
            $this->audit->record('billing.payment_recovered', $workspace, $subscription);
        }
        if (! $paid && in_array($subscription->status, ['active', 'trialing', 'past_due'], true)) {
            $graceEnds = now()->addDays((int) config('plans.grace_days'));
            $subscription->forceFill(['status' => 'grace_period', 'grace_ends_at' => $graceEnds])->save();
            $this->audit->record('billing.payment_failed', $workspace, $subscription, ['grace_ends_at' => $graceEnds->toIso8601String()]);
            $this->notifyBillingManagers($workspace, "A payment for the {$workspace->name} subscription failed. The plan stays active until {$graceEnds->toFormattedDateString()}; update the payment method before then to keep it.");
        }

        return ['applied', $workspace->id];
    }

    private function findSubscription(string $gateway, GatewayEvent $event): ?Subscription
    {
        $id = $event->string('subscription_id');

        return $id === null ? null : Subscription::query()->where('gateway', $gateway)->where('gateway_subscription_id', $id)->lockForUpdate()->first();
    }

    private function planForPrice(?string $priceId): ?string
    {
        if ($priceId === null) {
            return null;
        }
        foreach (Entitlements::planKeys() as $key) {
            if (in_array($priceId, Entitlements::planConfig($key)['stripe_prices'], true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Settles a bKash/Nagad redirect callback strictly after server-to-server verification.
     * Validates session existence, exact amount, and currency; writes an invoice and is idempotent.
     *
     * @param  array<string, mixed>  $raw
     * @return string applied | ignored | duplicate | mismatch
     */
    public function settleVerifiedRedirect(
        string $gateway,
        CheckoutSession $session,
        string $transactionId,
        int $amountMinor,
        string $currency,
        array $raw,
    ): string {
        return DB::transaction(function () use ($gateway, $session, $transactionId, $amountMinor, $currency, $raw): string {
            $locked = CheckoutSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'completed') {
                return 'duplicate';
            }
            if ($locked->gateway !== $gateway) {
                return 'ignored';
            }
            if (strtoupper($locked->currency) !== strtoupper($currency) || ($locked->amount !== null && $locked->amount !== $amountMinor)) {
                $this->audit->record('billing.payment_mismatch', $locked->workspace_id ? Workspace::query()->findOrFail($locked->workspace_id) : null, $locked, [
                    'gateway' => $gateway, 'expected_amount' => $locked->amount, 'received_amount' => $amountMinor,
                    'expected_currency' => $locked->currency, 'received_currency' => $currency,
                ]);

                return 'mismatch';
            }

            $eventId = "redirect:{$transactionId}";
            if (BillingEvent::query()->where('gateway', $gateway)->where('event_id', $eventId)->exists()) {
                return 'duplicate';
            }
            BillingEvent::query()->create([
                'gateway' => $gateway, 'event_id' => $eventId, 'type' => 'checkout.completed',
                'workspace_id' => $locked->workspace_id, 'payload' => $raw, 'occurred_at' => now(),
                'outcome' => 'applied', 'processed_at' => now(),
            ]);

            $workspace = Workspace::query()->findOrFail($locked->workspace_id);
            $locked->forceFill(['status' => 'completed', 'completed_at' => now()])->save();

            $now = now();
            $periodStart = $now->copy();
            $periodEnd = null;
            $description = '';

            if ($locked->kind === 'credits') {
                $pack = (array) config("plans.credit_packs.{$locked->pack_key}");
                $credits = (int) ($pack['credits'] ?? 0);
                $description = (string) ($pack['name'] ?? "{$credits} AI credits");
                $this->ledger->purchase($workspace, $credits, "purchase:{$locked->id}", "Bought {$description}");
                $this->audit->record('billing.credits_purchased', $workspace, $locked, ['pack' => $locked->pack_key, 'credits' => $credits, 'gateway' => $gateway, 'currency' => $currency]);
            } else {
                $subscription = Subscription::query()->firstOrNew(['workspace_id' => $workspace->id]);
                $plan = Entitlements::planConfig((string) $locked->plan_key);
                $interval = $locked->interval === 'year' ? 'year' : 'month';
                $description = "{$plan['name']} plan (prepaid {$interval})";
                // Extend from existing period end when renewing early, otherwise start from now.
                $base = ($locked->kind === 'renewal' && $subscription->exists && $subscription->current_period_end !== null && $subscription->current_period_end->isFuture())
                    ? $subscription->current_period_end->copy()
                    : $now->copy();
                $periodStart = $base->copy();
                $periodEnd = $interval === 'year' ? $base->copy()->addYear() : $base->copy()->addMonth();

                $subscription->forceFill([
                    'plan_key' => (string) $locked->plan_key,
                    'interval' => $interval,
                    'gateway' => $gateway,
                    'currency' => strtoupper($currency),
                    'gateway_subscription_id' => $locked->gateway_session_id ?? $transactionId,
                    'status' => 'active',
                    'current_period_start' => $periodStart,
                    'current_period_end' => $periodEnd,
                    'cancel_at_period_end' => false,
                    'auto_renew' => false,
                    'grace_ends_at' => null,
                    'renewal_reminded_at' => null,
                    'ended_at' => null,
                    'last_event_at' => $now,
                ])->save();
                $this->ledger->topUpAllowance($workspace);
                $this->audit->record($locked->kind === 'renewal' ? 'billing.renewed' : 'billing.subscribed', $workspace, $subscription, [
                    'plan' => $locked->plan_key, 'interval' => $interval, 'gateway' => $gateway, 'currency' => $currency, 'period_end' => $periodEnd->toIso8601String(),
                ]);
            }

            Invoice::query()->firstOrCreate(
                ['gateway_invoice_id' => "{$gateway}:{$transactionId}"],
                [
                    'workspace_id' => $workspace->id,
                    'gateway' => $gateway,
                    'number' => strtoupper($gateway).'-'.substr($transactionId, 0, 12),
                    'status' => 'paid',
                    'amount_due' => $amountMinor,
                    'amount_paid' => $amountMinor,
                    'currency' => strtoupper($currency),
                    'description' => $description,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'issued_at' => $now,
                    'paid_at' => $now,
                ],
            );

            return 'applied';
        });
    }

    public function notifyBillingManagers(Workspace $workspace, string $message, string $type = 'billing.payment_failed'): void
    {
        WorkspaceMembership::query()->with('user')->where('workspace_id', $workspace->id)->where('status', MembershipStatus::Active)->get()
            ->filter(fn (WorkspaceMembership $m): bool => in_array('billing.manage', $m->permissionKeys(), true))
            ->each(fn (WorkspaceMembership $m) => $m->user->notify(new BillingNotification($type, $workspace->id, $workspace->name, $message)));
    }
}
