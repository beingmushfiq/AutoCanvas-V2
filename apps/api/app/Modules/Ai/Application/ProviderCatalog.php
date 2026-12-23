<?php

declare(strict_types=1);

namespace App\Modules\Ai\Application;

use App\Modules\Ai\Domain\AiProviderKey;
use App\Modules\Ai\Providers\AiTextProvider;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Demo\Application\SimulationPolicy;
use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Carbon;

/**
 * Which providers exist, what each costs, and which billing routes are open for a workspace.
 * Never switches billing responsibility silently (AI_SYSTEM.md §3).
 */
final class ProviderCatalog
{
    /** @param array<string, AiTextProvider> $providers */
    public function __construct(private readonly array $providers, private readonly SecretVault $vault) {}

    public function provider(string $key): AiTextProvider
    {
        return $this->providers[$key] ?? throw new ApiException('ai.unknown_provider', 'This AI provider isn\'t available.', 422);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_values(array_filter(array_keys($this->providers), fn (string $k) => (bool) config("ai.providers.{$k}.enabled")));
    }

    /**
     * The providers this workspace may use. A live demo sandbox uses only the simulated provider,
     * even in production, where it is otherwise off (D-235).
     *
     * @return list<string>
     */
    public function keysFor(Workspace $workspace): array
    {
        if ($workspace->isDemo()) {
            return isset($this->providers['simulated']) && SimulationPolicy::allowsSimulatedAi($workspace) ? ['simulated'] : [];
        }

        return $this->keys();
    }

    public function isSimulated(string $key): bool
    {
        return $key === 'simulated';
    }

    public function model(string $key): ?string
    {
        $model = config("ai.providers.{$key}.model");

        return is_string($model) && $model !== '' ? $model : null;
    }

    /** @return array{input_usd_per_mtok: float, output_usd_per_mtok: float, source: string, verified_at: string}|null */
    public function price(string $key): ?array
    {
        $p = (array) config("ai.providers.{$key}.price");
        if (! is_numeric($p['input_usd_per_mtok'] ?? null) || ! is_numeric($p['output_usd_per_mtok'] ?? null) || ! is_string($p['verified_at'] ?? null)) {
            return null;
        }

        return [
            'input_usd_per_mtok' => (float) $p['input_usd_per_mtok'],
            'output_usd_per_mtok' => (float) $p['output_usd_per_mtok'],
            'source' => (string) ($p['source'] ?? ''),
            'verified_at' => $p['verified_at'],
        ];
    }

    /** Why managed (credit-paid) use isn't possible, or null when it is. */
    public function managedUnavailableReason(string $key): ?string
    {
        $price = $this->price($key);

        return match (true) {
            $this->model($key) === null => 'No model is configured for this provider yet.',
            ! is_string(config("ai.providers.{$key}.managed_key")) || config("ai.providers.{$key}.managed_key") === '' => 'AutoCanvas credits aren\'t set up for this provider yet. Add your own key to use it.',
            $price === null => 'This provider\'s price isn\'t configured, so it can\'t be charged in credits.',
            Carbon::parse($price['verified_at'])->lt(now()->subDays((int) config('ai.price_max_age_days'))) => 'This provider\'s price needs re-checking before it can be charged in credits.',
            default => null,
        };
    }

    /** Cost in micro-dollars for a token count, rounded up. */
    public function costUsdMicros(string $key, int $inputTokens, int $outputTokens): int
    {
        $price = $this->price($key);
        if ($price === null) {
            return 0;
        }

        return (int) ceil($inputTokens * $price['input_usd_per_mtok'] + $outputTokens * $price['output_usd_per_mtok']);
    }

    public function workspaceKey(Workspace $workspace, string $provider): ?AiProviderKey
    {
        return AiProviderKey::query()->where('workspace_id', $workspace->id)->where('provider_key', $provider)->first();
    }

    /**
     * Picks the route and key for a job. `auto` uses the workspace's own valid key when it has one,
     * otherwise credits; an explicit choice is never changed.
     *
     * @return array{route: string, api_key: string}
     */
    public function route(Workspace $workspace, string $provider, string $mode): array
    {
        $own = $this->workspaceKey($workspace, $provider);
        $ownUsable = $own !== null && $own->status !== 'invalid' && ! $this->isSimulated($provider);
        if ($mode === 'byok' || ($mode === 'auto' && $ownUsable)) {
            if (! $ownUsable) {
                throw new ApiException('ai.no_workspace_key', $own === null
                    ? 'Add your own key for this provider in Settings → AI first.'
                    : 'Your key for this provider was rejected. Update it in Settings → AI.', 422);
            }
            if ($this->model($provider) === null) {
                throw new ApiException('ai.no_model', 'No model is configured for this provider yet.', 422);
            }

            return ['route' => 'byok', 'api_key' => $this->vault->decrypt($own->encrypted_key)];
        }
        $reason = $this->managedUnavailableReason($provider);
        if ($reason !== null) {
            throw new ApiException('ai.managed_unavailable', $reason, 422);
        }

        return ['route' => 'managed', 'api_key' => (string) config("ai.providers.{$provider}.managed_key")];
    }

    /** @return list<array<string, mixed>> */
    public function describe(Workspace $workspace, int $typicalInputTokens): array
    {
        $out = [];
        foreach ($this->keysFor($workspace) as $key) {
            $own = $this->workspaceKey($workspace, $key);
            $price = $this->price($key);
            $maxCredits = $price === null ? null : CreditLedger::creditsFor(
                $this->costUsdMicros($key, $typicalInputTokens, (int) config('ai.max_output_tokens')),
            );
            $out[] = [
                'key' => $key,
                'name' => (string) config("ai.providers.{$key}.name"),
                'is_simulated' => $this->isSimulated($key),
                'model' => $this->model($key),
                'price' => $price,
                'max_credits_per_run' => $maxCredits,
                'managed' => ['available' => $this->managedUnavailableReason($key) === null, 'reason' => $this->managedUnavailableReason($key)],
                'byok' => [
                    'supported' => ! $this->isSimulated($key),
                    'key' => $own === null ? null : [
                        'hint' => $own->key_hint, 'status' => $own->status,
                        'last_tested_at' => $own->last_tested_at?->toIso8601String(), 'last_error' => $own->last_error,
                    ],
                ],
            ];
        }

        return $out;
    }
}
