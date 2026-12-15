<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

/** What checkout needs besides the session row. */
final readonly class CheckoutDetails
{
    public function __construct(
        public ?string $priceId,
        public string $successUrl,
        public string $cancelUrl,
        public ?string $customerId,
        public ?string $customerEmail,
        public string $description,
        public int $amount,
        public string $currency,
    ) {}
}
