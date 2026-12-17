<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Application;

use App\Modules\LocalPresence\Domain\GbpConnection;
use App\Modules\LocalPresence\Providers\BusinessProfileProvider;
use App\Modules\LocalPresence\Providers\FixtureProvider;
use App\Shared\Http\Errors\ApiException;

/**
 * The Google policy gate and capability registry (LOCAL_PRESENCE_AND_REPUTATION.md §3, §7).
 * While the gate is unresolved there is no Google adapter to call: only the fixture provider can be
 * connected, and each capability says whether it is available and why not.
 */
final class PolicyGate
{
    public function __construct(private readonly FixtureProvider $fixture) {}

    public function state(): string
    {
        return config('gbp.policy_gate') === 'cleared' ? 'cleared' : 'unresolved';
    }

    /** @return list<string> */
    public function providers(): array
    {
        // No Google adapter exists yet; clearing the gate alone doesn't create one.
        return ['fixture'];
    }

    public function provider(GbpConnection|string $connection): BusinessProfileProvider
    {
        $key = is_string($connection) ? $connection : $connection->provider;
        if ($key !== 'fixture') {
            throw new ApiException('gbp.policy_gate', 'Google Business Profile access isn\'t available: the Google policy path hasn\'t been confirmed yet.', 409);
        }

        return $this->fixture;
    }

    /**
     * @return list<array{key: string, label: string, available: bool, reason: string|null}>
     */
    public function capabilities(?GbpConnection $connection): array
    {
        $out = [];
        foreach ((array) config('gbp.capabilities') as $key => $c) {
            $reason = match (true) {
                $connection === null => 'Connect a profile first.',
                $connection->provider !== 'fixture' => 'Blocked until the Google policy path is confirmed.',
                ! $c['fixture'] => 'Not enabled: needs Google policy and endpoint validation first. Use Google Business Profile directly.',
                default => null,
            };
            $out[] = ['key' => (string) $key, 'label' => (string) $c['label'], 'available' => $reason === null, 'reason' => $reason];
        }

        return $out;
    }

    public function require(GbpConnection $connection, string $capability): void
    {
        foreach ($this->capabilities($connection) as $c) {
            if ($c['key'] === $capability && ! $c['available']) {
                throw new ApiException('gbp.capability_unavailable', $c['reason'] ?? 'Not available.', 409, ['capability' => $capability]);
            }
        }
    }
}
