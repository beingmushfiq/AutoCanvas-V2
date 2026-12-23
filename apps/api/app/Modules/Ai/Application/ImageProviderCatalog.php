<?php

declare(strict_types=1);

namespace App\Modules\Ai\Application;

use App\Modules\Ai\Domain\AiProviderKey;
use App\Modules\Ai\Providers\AiImageProvider;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Demo\Application\SimulationPolicy;
use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Carbon;

/** Image provider catalog, price verification and billing routing (mirrors ProviderCatalog). */
final class ImageProviderCatalog
{
    /** @param array<string, AiImageProvider> $providers */
    public function __construct(private readonly array $providers, private readonly SecretVault $vault) {}

    public function provider(string $key): AiImageProvider
    {
        return $this->providers[$key] ?? throw new ApiException('ai.unknown_provider', 'This AI image provider isn\'t available.', 422);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_values(array_filter(array_keys($this->providers), fn (string $k) => (bool) config("ai.image_providers.{$k}.enabled")));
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
        $model = config("ai.image_providers.{$key}.model");

        return is_string($model) && $model !== '' ? $model : null;
    }

    /** @return list<string> */
    public function sizes(string $key): array
    {
        $sizes = config("ai.image_providers.{$key}.sizes", ['1024x1024']);

        return is_array($sizes) ? array_values(array_map('strval', $sizes)) : ['1024x1024'];
    }

    /** @return array{usd_per_image_micros: int, source: string, verified_at: string}|null */
    public function price(string $key): ?array
    {
        $p = (array) config("ai.image_providers.{$key}.price");
        if (! is_numeric($p['usd_per_image_micros'] ?? null) || ! is_string($p['verified_at'] ?? null)) {
            return null;
        }

        return [
            'usd_per_image_micros' => (int) $p['usd_per_image_micros'],
            'source' => (string) ($p['source'] ?? ''),
            'verified_at' => $p['verified_at'],
        ];
    }

    public function managedUnavailableReason(string $key): ?string
    {
        $price = $this->price($key);

        return match (true) {
            $this->model($key) === null => 'No image model is configured for this provider yet.',
            ! is_string(config("ai.image_providers.{$key}.managed_key")) || config("ai.image_providers.{$key}.managed_key") === '' => 'AutoCanvas credits aren\'t set up for this image provider yet. Add your own key to use it.',
            $price === null => 'This provider\'s image price isn\'t configured, so it can\'t be charged in credits.',
            Carbon::parse($price['verified_at'])->lt(now()->subDays((int) config('ai.price_max_age_days'))) => 'This provider\'s image price needs re-checking before it can be charged in credits.',
            default => null,
        };
    }

    public function workspaceKey(Workspace $workspace, string $provider): ?AiProviderKey
    {
        return AiProviderKey::query()->where('workspace_id', $workspace->id)->where('provider_key', $provider)->first();
    }

    /** @return array{route: string, api_key: string} */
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
                throw new ApiException('ai.no_model', 'No image model is configured for this provider yet.', 422);
            }

            return ['route' => 'byok', 'api_key' => $this->vault->decrypt($own->encrypted_key)];
        }
        $reason = $this->managedUnavailableReason($provider);
        if ($reason !== null) {
            throw new ApiException('ai.managed_unavailable', $reason, 422);
        }

        return ['route' => 'managed', 'api_key' => (string) config("ai.image_providers.{$provider}.managed_key")];
    }

    /** @return list<array<string, mixed>> */
    public function describe(Workspace $workspace): array
    {
        $out = [];
        foreach ($this->keysFor($workspace) as $key) {
            $own = $this->workspaceKey($workspace, $key);
            $price = $this->price($key);
            $out[] = [
                'key' => $key,
                'name' => (string) config("ai.image_providers.{$key}.name"),
                'is_simulated' => $this->isSimulated($key),
                'model' => $this->model($key),
                'sizes' => $this->sizes($key),
                'price' => $price,
                'credits_per_image' => $price === null ? null : CreditLedger::creditsFor($price['usd_per_image_micros']),
                'managed' => ['available' => $this->managedUnavailableReason($key) === null, 'reason' => $this->managedUnavailableReason($key)],
                'byok' => [
                    'supported' => ! $this->isSimulated($key),
                    'key' => $own === null ? null : [
                        'hint' => $own->key_hint,
                        'status' => $own->status,
                        'last_tested_at' => $own->last_tested_at?->toIso8601String(),
                        'last_error' => $own->last_error,
                    ],
                ],
            ];
        }

        return $out;
    }
}
