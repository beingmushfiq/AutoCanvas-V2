<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Application\BillingService;
use App\Modules\Billing\Application\BillingWebhooks;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Invoice;
use App\Modules\Billing\Gateways\GatewayManager;
use App\Modules\Billing\Gateways\WebhookRejected;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BillingController
{
    public function __construct(private readonly BillingService $billing, private readonly GatewayManager $gateways) {}

    public function overview(WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->billing->overview($ctx)]);
    }

    public function plans(Entitlements $entitlements, WorkspaceContext $ctx): JsonResponse
    {
        $plans = [];
        foreach (Entitlements::planKeys() as $key) {
            $plan = Entitlements::planConfig($key);
            if ($plan['public']) {
                $plans[] = [
                    'key' => $key, 'name' => $plan['name'], 'description' => $plan['description'], 'placeholder' => $plan['placeholder'],
                    'prices' => $plan['prices'], 'currency' => (string) config('plans.currency'), 'entitlements' => $plan['entitlements'],
                    'current' => $entitlements->planKey($ctx->workspace) === $key,
                ];
            }
        }
        $packs = [];
        foreach ((array) config('plans.credit_packs') as $key => $pack) {
            $pack = (array) $pack;
            $packs[] = ['key' => (string) $key, 'name' => (string) ($pack['name'] ?? $key), 'credits' => (int) ($pack['credits'] ?? 0), 'price' => (int) ($pack['price'] ?? 0), 'placeholder' => (bool) ($pack['placeholder'] ?? true)];
        }
        $labels = [];
        foreach ((array) config('plans.labels') as $key => $meta) {
            $labels[] = ['key' => (string) $key, 'label' => (string) ((array) $meta)['label']];
        }

        return new JsonResponse(['data' => ['plans' => $plans, 'credit_packs' => $packs, 'labels' => $labels, 'currency' => (string) config('plans.currency')]]);
    }

    public function checkout(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate(['plan' => ['required', 'string', 'max:40'], 'interval' => ['required', Rule::in(['month', 'year'])]]);

        return new JsonResponse(['data' => ['url' => $this->billing->checkout($ctx, (string) $data['plan'], (string) $data['interval'])]]);
    }

    public function buyCredits(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate(['pack' => ['required', 'string', 'max:40']]);

        return new JsonResponse(['data' => ['url' => $this->billing->buyCredits($ctx, (string) $data['pack'])]]);
    }

    public function changePlan(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate(['plan' => ['required', 'string', 'max:40'], 'interval' => ['required', Rule::in(['month', 'year'])]]);
        $this->billing->changePlan($ctx, (string) $data['plan'], (string) $data['interval']);

        return $this->overview($ctx);
    }

    public function cancel(WorkspaceContext $ctx): JsonResponse
    {
        $this->billing->cancel($ctx);

        return $this->overview($ctx);
    }

    public function resume(WorkspaceContext $ctx): JsonResponse
    {
        $this->billing->resume($ctx);

        return $this->overview($ctx);
    }

    public function portal(WorkspaceContext $ctx): JsonResponse
    {
        $url = $this->billing->portal($ctx) ?? throw new ApiException('billing.no_portal', 'There is no billing portal for this subscription.', 409);

        return new JsonResponse(['data' => ['url' => $url]]);
    }

    public function invoices(Workspace $workspace): JsonResponse
    {
        $invoices = Invoice::query()->where('workspace_id', $workspace->id)->orderByDesc('issued_at')->limit(50)->get();

        return new JsonResponse(['data' => $invoices->map(fn (Invoice $i): array => [
            'id' => $i->id, 'number' => $i->number, 'status' => $i->status, 'amount_due' => $i->amount_due, 'amount_paid' => $i->amount_paid,
            'currency' => $i->currency, 'description' => $i->description, 'hosted_url' => $i->hosted_url, 'simulated' => $i->gateway === 'simulated',
            'period_start' => $i->period_start?->toIso8601String(), 'period_end' => $i->period_end?->toIso8601String(),
            'issued_at' => $i->issued_at->toIso8601String(), 'paid_at' => $i->paid_at?->toIso8601String(),
        ])->all()]);
    }

    // --- Simulated gateway: the "provider's" checkout page and test controls (local and tests only) ---

    public function simulatedSession(Workspace $workspace, string $session): JsonResponse
    {
        $row = $this->simulatedSessionRow($workspace, $session);
        $plan = $row->plan_key ? Entitlements::planConfig($row->plan_key) : null;
        $pack = $row->pack_key ? (array) config("plans.credit_packs.{$row->pack_key}") : null;

        return new JsonResponse(['data' => [
            'id' => $row->id, 'kind' => $row->kind, 'status' => $row->status,
            'description' => $plan ? "{$plan['name']} plan, billed ".($row->interval === 'year' ? 'yearly' : 'monthly') : (string) ($pack['name'] ?? ''),
            'amount' => $plan ? $plan['prices'][$row->interval === 'year' ? 'year' : 'month'] : (int) ($pack['price'] ?? 0),
            'currency' => (string) config('plans.currency'),
        ]]);
    }

    public function simulatedComplete(Request $request, Workspace $workspace, string $session): JsonResponse
    {
        $data = $request->validate(['outcome' => ['required', Rule::in(['pay', 'decline'])]]);
        $row = $this->simulatedSessionRow($workspace, $session);
        if ($row->status !== 'open') {
            throw new ApiException('billing.checkout_closed', 'This checkout is already finished.', 409);
        }
        $this->gateways->simulated()->completeCheckout($row, $data['outcome'] === 'pay');

        return new JsonResponse(['data' => ['status' => $row->refresh()->status]]);
    }

    public function simulatedRenew(Request $request, WorkspaceContext $ctx, Entitlements $entitlements): JsonResponse
    {
        $this->ensureSimulated();
        $data = $request->validate(['outcome' => ['required', Rule::in(['paid', 'failed'])]]);
        $subscription = $entitlements->subscription($ctx->workspace);
        if ($subscription === null || $subscription->gateway !== 'simulated' || ! $subscription->isLive()) {
            throw new ApiException('billing.no_subscription', 'This workspace has no active simulated subscription.', 409);
        }
        $this->gateways->simulated()->renew($subscription, $data['outcome'] === 'paid');

        return $this->overview($ctx);
    }

    // --- Webhooks (public, verified by signature) ---

    public function webhook(Request $request, BillingWebhooks $webhooks, string $gateway): JsonResponse
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower((string) $name)] = (string) ($values[0] ?? '');
        }
        try {
            $outcome = $webhooks->handle($gateway, $request->getContent(), $headers);
        } catch (WebhookRejected) {
            return new JsonResponse(['error' => ['code' => 'billing.webhook_rejected', 'message' => 'The webhook could not be verified.']], 400);
        }

        return new JsonResponse(['received' => true, 'outcome' => $outcome]);
    }

    private function simulatedSessionRow(Workspace $workspace, string $session): CheckoutSession
    {
        $this->ensureSimulated();

        return CheckoutSession::query()->where('workspace_id', $workspace->id)->where('gateway', 'simulated')->whereKey($session)->first()
            ?? throw new ApiException('not_found', 'Checkout not found.', 404);
    }

    private function ensureSimulated(): void
    {
        if (config('billing.gateway') !== 'simulated') {
            throw new ApiException('not_found', 'Not found.', 404);
        }
    }
}
