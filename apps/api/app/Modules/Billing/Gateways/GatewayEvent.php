<?php

declare(strict_types=1);

namespace App\Modules\Billing\Gateways;

use Carbon\CarbonImmutable;

/**
 * A provider event in AutoCanvas terms. Types: checkout.completed, subscription.updated,
 * subscription.deleted, invoice.paid, invoice.payment_failed, or ignored.
 */
final readonly class GatewayEvent
{
    /** @param array<string, mixed> $data */
    public function __construct(
        public string $id,
        public string $type,
        public CarbonImmutable $occurredAt,
        public array $data,
    ) {}

    public function string(string $key): ?string
    {
        $v = $this->data[$key] ?? null;

        return is_string($v) && $v !== '' ? $v : null;
    }

    public function int(string $key): ?int
    {
        $v = $this->data[$key] ?? null;

        return is_int($v) ? $v : (is_numeric($v) ? (int) $v : null);
    }

    public function time(string $key): ?CarbonImmutable
    {
        $v = $this->int($key);

        return $v !== null ? CarbonImmutable::createFromTimestamp($v, 'UTC') : null;
    }
}
