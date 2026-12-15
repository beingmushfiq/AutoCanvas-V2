<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use Carbon\CarbonImmutable;

final readonly class CheckoutResult
{
    public function __construct(public string $sessionId, public string $url, public ?CarbonImmutable $expiresAt) {}
}
