<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Billing\Domain\Subscription;

/**
 * Keeps the billing domain independent of any one payment provider (BILLING.md §6). The gateway
 * owns payment collection; AutoCanvas learns outcomes only from verified webhooks.
 */
interface PaymentGateway
{
    public function key(): string;

    public function isSimulated(): bool;

    /** Starts a hosted checkout. Returns the provider's session id and where to send the person. */
    public function createCheckout(CheckoutSession $session, CheckoutDetails $details): CheckoutResult;

    public function changePlan(Subscription $subscription, string $planKey, string $interval): void;

    /** Cancels at the end of the paid period. */
    public function cancel(Subscription $subscription): void;

    public function resume(Subscription $subscription): void;

    /** A page where the customer manages payment methods and invoices, if the gateway has one. */
    public function portalUrl(Subscription $subscription, string $returnUrl): ?string;

    /**
     * Verifies the signature and translates the provider's event.
     *
     * @param  array<string, string>  $headers  lower-cased header names
     *
     * @throws WebhookRejected
     */
    public function parseWebhook(string $payload, array $headers): GatewayEvent;
}
