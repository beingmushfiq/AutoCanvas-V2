<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

use App\Modules\Demo\Application\SimulationPolicy;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;

/** The providers this environment can connect, plus honest status for planned ones. */
final class ConnectorRegistry
{
    /** @var array<string, ProviderConnector> */
    private array $connectors = [];

    public function register(ProviderConnector $connector): void
    {
        $this->connectors[$connector->key()] = $connector;
    }

    /** @return array<string, ProviderConnector> */
    public function available(): array
    {
        return $this->connectors;
    }

    public function get(string $key): ProviderConnector
    {
        return $this->connectors[$key] ?? throw new ApiException(
            'connection.provider_unavailable',
            'This network can\'t be connected yet.',
            404,
        );
    }

    /**
     * @return list<array{key: string, name: string, description: string, is_test: bool, availability: string, unavailable_reason: string|null, scopes: list<array{scope: string, reason: string}>, capability_keys: list<string>}>
     */
    public function catalog(?Workspace $workspace = null): array
    {
        $items = [];
        foreach ($this->connectors as $c) {
            // The simulated network shows only where it may be used (D-235).
            if ($c->isTest() && ! SimulationPolicy::allowsTestNetwork($workspace)) {
                continue;
            }
            $items[] = [
                'key' => $c->key(), 'name' => $c->name(), 'description' => $c->description(), 'is_test' => $c->isTest(),
                'availability' => 'available', 'unavailable_reason' => null,
                'scopes' => $c->scopes(), 'capability_keys' => $c->capabilityKeys(),
            ];
        }
        /** @var array<string, string> $planned */
        $planned = config('connectors.planned', []);
        foreach ($planned as $key => $name) {
            if (isset($this->connectors[$key])) {
                continue;
            }
            $items[] = [
                'key' => $key, 'name' => $name, 'description' => '', 'is_test' => false,
                'availability' => 'app_review_required',
                'unavailable_reason' => "{$name} needs an approved developer app before accounts can be connected.",
                'scopes' => [], 'capability_keys' => [],
            ];
        }

        return $items;
    }
}
