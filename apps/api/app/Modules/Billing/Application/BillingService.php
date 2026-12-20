<?php

declare(strict_types=1);

namespace App\Modules\Billing\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Subscription;
use App\Modules\Billing\Gateways\CheckoutDetails;
use App\Modules\Billing\Gateways\GatewayManager;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;

/**
 * Starts and changes subscriptions through the gateway. Nothing here marks a plan as paid: that
 * only happens when the gateway's verified webhook arrives (BILLING.md §6).
 */
final class BillingService
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly Entitlements $entitlements,
        private readonly CreditLedger $ledger,
        private readonly BillingWebhooks $webhooks,
        private readonly AuditLog $audit,
    ) {}

    /** @return array{url: string, gateway: string, currency: string, session_id: string} */
    public function checkout(WorkspaceContext $ctx, string $planKey, string $interval, ?string $gatewayKey = null, ?string $currency = null): array
    {
        $this->ensureSelfBilled($ctx->workspace);
        $plan = Entitlements::planConfig($planKey);
        if (! $plan['public'] || $plan['prices']['month'] === 0) {
            throw new ApiException('billing.unknown_plan', 'Choose a paid plan to subscribe to.', 422, ['fields' => ['plan' => ['Choose a paid plan.']]]);
        }
        $current = $this->entitlements->subscription($ctx->workspace);
        if ($current !== null && $current->isLive()) {
            throw new ApiException('billing.already_subscribed', 'This workspace already has a subscription. Change its plan instead.', 409);
        }
        $resolved = $this->gateways->resolve($gatewayKey, $currency);
        $period = $interval === 'year' ? 'year' : 'month';
        $amount = $resolved['currency'] === 'BDT' ? $plan['prices_bdt'][$period] : $plan['prices'][$period];

        return $this->startCheckout($ctx, 'subscription', ['plan_key' => $planKey, 'interval' => $interval], new CheckoutDetails(
            $resolved['currency'] === 'USD' ? $plan['stripe_prices'][$period] : null,
            $this->returnUrl('done'), $this->returnUrl('cancelled'),
            $current?->gateway_customer_id, $ctx->user->email, "{$plan['name']} plan", $amount, $resolved['currency'],
        ), $resolved['gateway']->key());
    }

    /** @return array{url: string, gateway: string, currency: string, session_id: string} */
    public function buyCredits(WorkspaceContext $ctx, string $packKey, ?string $gatewayKey = null, ?string $currency = null): array
    {
        $this->ensureSelfBilled($ctx->workspace);
        $pack = config("plans.credit_packs.{$packKey}");
        if (! is_array($pack)) {
            throw new ApiException('billing.unknown_pack', 'That credit pack doesn\'t exist.', 422, ['fields' => ['pack' => ['Choose one of the listed packs.']]]);
        }
        $current = $this->entitlements->subscription($ctx->workspace);
        $resolved = $this->gateways->resolve($gatewayKey, $currency);
        $amount = $resolved['currency'] === 'BDT' ? (int) ($pack['price_bdt'] ?? 0) : (int) ($pack['price'] ?? 0);

        return $this->startCheckout($ctx, 'credits', ['pack_key' => $packKey], new CheckoutDetails(
            $resolved['currency'] === 'USD' && is_string($pack['stripe_price'] ?? null) ? $pack['stripe_price'] : null,
            $this->returnUrl('done'), $this->returnUrl('cancelled'),
            $current?->gateway_customer_id, $ctx->user->email, (string) ($pack['name'] ?? $packKey), $amount, $resolved['currency'],
        ), $resolved['gateway']->key());
    }

    /**
     * Prepaid renewal checkout for non-auto-renewing gateways (bKash, Nagad).
     *
     * @return array{url: string, gateway: string, currency: string, session_id: string}
     */
    public function renewPrepaid(WorkspaceContext $ctx, ?string $gatewayKey = null): array
    {
        $this->ensureSelfBilled($ctx->workspace);
        $subscription = $this->liveSubscription($ctx->workspace);
        if ($subscription->auto_renew) {
            throw new ApiException('billing.auto_renew_enabled', 'This subscription renews automatically.', 409);
        }
        $plan = Entitlements::planConfig($subscription->plan_key);
        $period = $subscription->interval === 'year' ? 'year' : 'month';
        $resolved = $this->gateways->resolve($gatewayKey ?? $subscription->gateway, $subscription->currency);
        $amount = $resolved['currency'] === 'BDT' ? $plan['prices_bdt'][$period] : $plan['prices'][$period];

        return $this->startCheckout($ctx, 'renewal', ['plan_key' => $subscription->plan_key, 'interval' => $subscription->interval], new CheckoutDetails(
            null, $this->returnUrl('done'), $this->returnUrl('cancelled'),
            $subscription->gateway_customer_id, $ctx->user->email, "{$plan['name']} plan renewal", $amount, $resolved['currency'],
        ), $resolved['gateway']->key());
    }

    public function changePlan(WorkspaceContext $ctx, string $planKey, string $interval): Subscription
    {
        $subscription = $this->liveSubscription($ctx->workspace);
        $plan = Entitlements::planConfig($planKey);
        if (! $plan['public'] || $plan['prices']['month'] === 0) {
            throw new ApiException('billing.unknown_plan', 'To move to the free plan, cancel the subscription instead.', 422, ['fields' => ['plan' => ['Choose a paid plan.']]]);
        }
        if ($subscription->plan_key === $planKey && $subscription->interval === $interval && ! $subscription->cancel_at_period_end) {
            throw new ApiException('billing.no_change', 'The workspace is already on this plan.', 409);
        }
        $clients = $this->entitlements->used($ctx->workspace, 'client_workspaces');
        $allowed = (int) ($plan['entitlements']['client_workspaces'] ?? 0);
        if ($clients > $allowed) {
            throw new ApiException('billing.downgrade_blocked', "The {$plan['name']} plan allows {$allowed} client workspaces and this workspace manages {$clients}. Release clients first.", 422, [
                'entitlement' => 'client_workspaces', 'limit' => $allowed, 'used' => $clients,
            ]);
        }
        $this->gateways->for($subscription->gateway)->changePlan($subscription, $planKey, $interval);
        $this->audit->record('billing.plan_change_requested', $ctx->workspace, $subscription, ['from' => $subscription->plan_key, 'to' => $planKey, 'interval' => $interval], $ctx->user);

        return $subscription->refresh();
    }

    public function cancel(WorkspaceContext $ctx): Subscription
    {
        $subscription = $this->liveSubscription($ctx->workspace);
        $this->gateways->for($subscription->gateway)->cancel($subscription);
        $this->audit->record('billing.cancel_requested', $ctx->workspace, $subscription, ['period_end' => $subscription->current_period_end?->toIso8601String()], $ctx->user);

        return $subscription->refresh();
    }

    public function resume(WorkspaceContext $ctx): Subscription
    {
        $subscription = $this->liveSubscription($ctx->workspace);
        $this->gateways->for($subscription->gateway)->resume($subscription);
        $this->audit->record('billing.resumed', $ctx->workspace, $subscription, [], $ctx->user);

        return $subscription->refresh();
    }

    public function portal(WorkspaceContext $ctx): ?string
    {
        $subscription = $this->entitlements->subscription($ctx->workspace);

        return $subscription ? $this->gateways->for($subscription->gateway)->portalUrl($subscription, $this->returnUrl(null)) : null;
    }

    /**
     * Daily: a grace period that ran out suspends the plan. For the simulated gateway, also plays
     * the provider's part at the end of a period (renew, or end a cancelled subscription).
     */
    public function tick(): void
    {
        Subscription::query()->where('status', 'grace_period')->where('grace_ends_at', '<=', now())->get()->each(function (Subscription $s): void {
            $s->forceFill(['status' => 'suspended', 'grace_ends_at' => null])->save();
            $this->audit->record('billing.suspended', $s->workspace, $s, ['reason' => 'grace_period_ended']);
            $this->webhooks->notifyBillingManagers($s->workspace, "The {$s->workspace->name} subscription is suspended because payment didn't go through. The workspace now has free-plan limits; nothing was deleted.");
        });

        // Prepaid (bKash/Nagad) renewal reminders and expiry handling.
        $remindBefore = now()->addDays(max(1, (int) config('billing.renewal_reminder_days', 5)));
        Subscription::query()->where('auto_renew', false)->where('status', 'active')
            ->whereNotNull('current_period_end')->where('current_period_end', '>', now())->where('current_period_end', '<=', $remindBefore)
            ->whereNull('renewal_reminded_at')->get()
            ->each(function (Subscription $s): void {
                $s->forceFill(['renewal_reminded_at' => now()])->save();
                $this->webhooks->notifyBillingManagers($s->workspace, "Your {$s->workspace->name} prepaid subscription ends on {$s->current_period_end?->toFormattedDateString()}. Renew via bKash or Nagad before then to avoid interruption.", 'billing.renewal_due');
            });

        Subscription::query()->where('auto_renew', false)->where('status', 'active')
            ->whereNotNull('current_period_end')->where('current_period_end', '<=', now())->get()
            ->each(function (Subscription $s): void {
                $graceEnds = now()->addDays((int) config('plans.grace_days'));
                $s->forceFill(['status' => 'grace_period', 'grace_ends_at' => $graceEnds])->save();
                $this->audit->record('billing.prepaid_expired', $s->workspace, $s, ['grace_ends_at' => $graceEnds->toIso8601String()]);
                $this->webhooks->notifyBillingManagers($s->workspace, "Your {$s->workspace->name} prepaid period ended. Renew before {$graceEnds->toFormattedDateString()} to keep your plan.");
            });

        if (config('billing.gateway') !== 'simulated') {
            return;
        }
        Subscription::query()->where('gateway', 'simulated')->whereIn('status', Subscription::LIVE)->where('current_period_end', '<=', now())->get()
            ->each(function (Subscription $s): void {
                $s->cancel_at_period_end ? $this->gateways->simulated()->end($s) : $this->gateways->simulated()->renew($s, true);
            });
    }

    /** @return array<string, mixed> */
    public function overview(WorkspaceContext $ctx): array
    {
        $ws = $ctx->workspace;
        $this->ledger->ensureMonthlyAllowance($ws);
        $subscription = $this->entitlements->subscription($ws);
        $limits = $this->entitlements->limits($ws);
        $manage = $ctx->can('billing.manage');
        $labels = (array) config('plans.labels');
        $rows = [];
        foreach ($labels as $key => $meta) {
            $meta = (array) $meta;
            $limit = $limits[$key] ?? null;
            if ($key === 'client_workspaces' || $key === 'client_ai_credits') {
                if ((int) $limit === 0) {
                    continue;
                }
            }
            $rows[] = [
                'key' => (string) $key, 'label' => (string) ($meta['label'] ?? $key), 'limit' => $limit,
                'used' => in_array($key, ['monthly_ai_credits', 'analytics_history_days', 'white_label'], true) ? null : $this->entitlements->used($ws, (string) $key),
            ];
        }
        $parent = $ws->parent;

        return [
            'plan' => ['key' => $this->entitlements->planKey($ws), 'name' => $this->entitlements->planName($ws)],
            'managed_by' => $parent ? ['id' => $parent->id, 'name' => $parent->name] : null,
            'subscription' => $subscription ? [
                'status' => $subscription->status, 'plan_key' => $subscription->plan_key, 'interval' => $subscription->interval,
                'current_period_end' => $subscription->current_period_end?->toIso8601String(), 'cancel_at_period_end' => $subscription->cancel_at_period_end,
                'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(), 'gateway' => $subscription->gateway,
                'currency' => $subscription->currency, 'auto_renew' => $subscription->auto_renew,
            ] : null,
            'entitlements' => $rows,
            'credits' => [
                'balance' => $this->ledger->balance($ws), 'monthly_allowance' => $this->ledger->monthlyAllowance($ws),
                'allowance_left' => $this->ledger->allowanceLeft($ws), 'purchased' => $this->ledger->purchasedBalance($ws),
            ],
            'can_manage' => $manage && $parent === null,
            'gateway' => ['key' => $this->gateways->default()->key(), 'simulated' => $this->gateways->default()->isSimulated()],
            'available_gateways' => $this->gateways->available(),
        ];
    }

    /**
     * @param  array<string, string>  $attributes
     * @return array{url: string, gateway: string, currency: string, session_id: string}
     */
    private function startCheckout(WorkspaceContext $ctx, string $kind, array $attributes, CheckoutDetails $details, ?string $gatewayKey = null): array
    {
        $gateway = $gatewayKey !== null ? $this->gateways->for($gatewayKey) : $this->gateways->default();
        $session = CheckoutSession::query()->create($attributes + [
            'workspace_id' => $ctx->workspace->id, 'gateway' => $gateway->key(), 'kind' => $kind,
            'currency' => strtoupper($details->currency), 'amount' => $details->amount, 'created_by' => $ctx->user->id,
        ]);
        $result = $gateway->createCheckout($session, $details);
        $session->forceFill(['gateway_session_id' => $result->sessionId, 'url' => $result->url, 'expires_at' => $result->expiresAt])->save();
        $this->audit->record('billing.checkout_started', $ctx->workspace, $session, $attributes + ['kind' => $kind, 'gateway' => $gateway->key(), 'currency' => strtoupper($details->currency)], $ctx->user);

        return ['url' => $result->url, 'gateway' => $gateway->key(), 'currency' => strtoupper($details->currency), 'session_id' => $session->id];
    }

    private function liveSubscription(Workspace $workspace): Subscription
    {
        $subscription = $this->entitlements->subscription($workspace);
        if ($subscription === null || ! $subscription->isLive()) {
            throw new ApiException('billing.no_subscription', 'This workspace has no active subscription.', 409);
        }

        return $subscription;
    }

    private function ensureSelfBilled(Workspace $workspace): void
    {
        if ($workspace->parent_workspace_id !== null) {
            throw new ApiException('billing.managed_by_agency', 'This client workspace is billed through its agency.', 409);
        }
    }

    private function returnUrl(?string $checkout): string
    {
        return rtrim((string) config('app.web_url'), '/').'/billing'.($checkout ? "?checkout={$checkout}" : '');
    }
}
