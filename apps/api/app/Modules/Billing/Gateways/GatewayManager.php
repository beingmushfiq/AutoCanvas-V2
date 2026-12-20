<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use App\Shared\Http\Errors\ApiException;

final class GatewayManager
{
    public function __construct(
        private readonly StripeGateway $stripe,
        private readonly BkashGateway $bkash,
        private readonly NagadGateway $nagad,
        private readonly SimulatedGateway $simulated,
    ) {}

    /** The gateway new checkouts use when none is specified. */
    public function default(): PaymentGateway
    {
        return $this->for((string) config('billing.gateway'));
    }

    /** @throws WebhookRejected for an unknown gateway */
    public function for(string $key): PaymentGateway
    {
        return match ($key) {
            'stripe' => $this->stripe,
            'bkash' => $this->bkash,
            'nagad' => $this->nagad,
            'simulated' => $this->simulated,
            default => throw new WebhookRejected("Unknown payment gateway {$key}."),
        };
    }

    public function bkash(): BkashGateway
    {
        return $this->bkash;
    }

    public function nagad(): NagadGateway
    {
        return $this->nagad;
    }

    public function simulated(): SimulatedGateway
    {
        return $this->simulated;
    }

    /**
     * Honest gateway availability matrix shown to customers on the Billing page.
     *
     * @return list<array{key: string, label: string, currencies: list<string>, enabled: bool, simulated: bool, recurring: bool, reason: string|null}>
     */
    public function available(): array
    {
        $stripeReady = is_string(config('billing.stripe.secret')) && config('billing.stripe.secret') !== '';
        $simEnabled = config('billing.gateway') === 'simulated' && ! app()->isProduction();

        $rows = [
            [
                'key' => 'stripe',
                'label' => 'Stripe (Cards)',
                'currencies' => ['USD'],
                'enabled' => $stripeReady,
                'simulated' => false,
                'recurring' => true,
                'reason' => $stripeReady ? null : 'Stripe credentials are not configured on this deployment.',
            ],
            [
                'key' => 'bkash',
                'label' => 'bKash',
                'currencies' => ['BDT'],
                'enabled' => $this->bkash->isConfigured(),
                'simulated' => false,
                'recurring' => false,
                'reason' => $this->bkash->isConfigured() ? null : 'bKash merchant credentials are not configured yet.',
            ],
            [
                'key' => 'nagad',
                'label' => 'Nagad',
                'currencies' => ['BDT'],
                'enabled' => $this->nagad->isConfigured(),
                'simulated' => false,
                'recurring' => false,
                'reason' => $this->nagad->isConfigured() ? null : 'Nagad merchant credentials are not configured yet.',
            ],
        ];

        if ($simEnabled) {
            $rows[] = [
                'key' => 'simulated',
                'label' => 'Simulated checkout (local/test only)',
                'currencies' => ['USD', 'BDT'],
                'enabled' => true,
                'simulated' => true,
                'recurring' => true,
                'reason' => null,
            ];
        }

        return $rows;
    }

    /**
     * Resolve requested gateway & currency cleanly, rejecting unsupported combinations or unconfigured providers.
     *
     * @return array{gateway: PaymentGateway, currency: string}
     */
    public function resolve(?string $gatewayKey, ?string $currency): array
    {
        $curr = strtoupper($currency ?? ($gatewayKey === 'bkash' || $gatewayKey === 'nagad' ? 'BDT' : (string) config('plans.currency', 'USD')));
        if (! in_array($curr, ['USD', 'BDT'], true)) {
            throw new ApiException('billing.currency_unsupported', 'Supported currencies are USD and BDT.', 422);
        }

        $key = $gatewayKey ?? (config('billing.gateway') === 'simulated' && ! app()->isProduction()
            ? 'simulated'
            : ($curr === 'BDT' ? 'bkash' : 'stripe'));

        $info = collect($this->available())->firstWhere('key', $key);
        if ($info === null) {
            throw new ApiException('billing.unknown_gateway', 'Choose a supported payment method.', 422);
        }
        if (! in_array($curr, $info['currencies'], true)) {
            throw new ApiException('billing.currency_mismatch', "{$info['label']} does not support {$curr} payments.", 422);
        }
        if (! $info['enabled']) {
            throw new ApiException('billing.not_configured', $info['reason'] ?? 'This payment method is not configured.', 503);
        }

        return ['gateway' => $this->for($key), 'currency' => $curr];
    }
}
