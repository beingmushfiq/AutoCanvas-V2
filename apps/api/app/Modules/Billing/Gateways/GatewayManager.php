<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

final class GatewayManager
{
    public function __construct(private readonly StripeGateway $stripe, private readonly SimulatedGateway $simulated) {}

    /** The gateway new checkouts use. */
    public function default(): PaymentGateway
    {
        return $this->for((string) config('billing.gateway'));
    }

    /** @throws WebhookRejected for an unknown gateway */
    public function for(string $key): PaymentGateway
    {
        return match ($key) {
            'stripe' => $this->stripe,
            'simulated' => $this->simulated,
            default => throw new WebhookRejected("Unknown payment gateway {$key}."),
        };
    }

    public function simulated(): SimulatedGateway
    {
        return $this->simulated;
    }
}
