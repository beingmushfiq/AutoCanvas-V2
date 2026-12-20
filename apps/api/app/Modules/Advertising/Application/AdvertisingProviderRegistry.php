<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Application;

use App\Modules\Advertising\Contracts\AdvertisingProviderAdapter;
use App\Modules\PlatformAdmin\Application\PlatformControls;
use App\Shared\Http\Errors\ApiException;

/**
 * Registry of official advertising providers and optional live HTTP adapters.
 * Zero simulated providers, accounts, or mock adapters are registered at runtime.
 */
final class AdvertisingProviderRegistry
{
    /** @var array<string, AdvertisingProviderAdapter> */
    private array $adapters = [];

    public function registerAdapter(AdvertisingProviderAdapter $adapter): void
    {
        $this->adapters[$adapter->providerKey()] = $adapter;
    }

    public function adapter(string $provider): ?AdvertisingProviderAdapter
    {
        return $this->adapters[$provider] ?? null;
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return ['meta', 'google', 'tiktok', 'linkedin'];
    }

    /** @return list<array<string, mixed>> */
    public function descriptors(): array
    {
        $out = [];
        foreach (self::keys() as $key) {
            $out[] = $this->descriptor($key);
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function descriptor(string $key): array
    {
        $cfg = config("advertising.providers.{$key}");
        if (! is_array($cfg)) {
            throw new ApiException('advertising.unknown_provider', 'Unknown advertising provider.', 422);
        }

        /** @var list<string> $requiredEnv */
        $requiredEnv = array_values(array_map('strval', is_array($cfg['required_env'] ?? null) ? $cfg['required_env'] : []));
        $configured = $this->isConfigured($key, $cfg);
        $approved = (bool) ($cfg['access_approved'] ?? false);

        $status = match (true) {
            PlatformControls::isEnabled('ads.read_only') || PlatformControls::isEnabled('ads.pause_mutations') => 'temporarily_disabled',
            ! $configured => 'awaiting_credentials',
            ! $approved => 'awaiting_approval',
            default => 'available',
        };

        /** @var list<string> $limitations */
        $limitations = array_values(array_map('strval', is_array($cfg['limitations'] ?? null) ? $cfg['limitations'] : []));

        return [
            'key' => $key,
            'name' => (string) ($cfg['name'] ?? ucfirst($key)),
            'api_version' => (string) ($cfg['api_version'] ?? 'unknown'),
            'hierarchy' => (string) ($cfg['hierarchy'] ?? ''),
            'status' => $status,
            'configured' => $configured,
            'docs_url' => (string) ($cfg['docs_url'] ?? ''),
            'limitations' => $limitations,
            'required_env' => $requiredEnv,
        ];
    }

    /** @param array<string, mixed> $cfg */
    private function isConfigured(string $key, array $cfg): bool
    {
        return match ($key) {
            'meta', 'tiktok' => $this->nonEmpty($cfg['app_id'] ?? null) && $this->nonEmpty($cfg['app_secret'] ?? null) && $this->nonEmpty($cfg['redirect_uri'] ?? null),
            'google' => $this->nonEmpty($cfg['client_id'] ?? null) && $this->nonEmpty($cfg['client_secret'] ?? null) && $this->nonEmpty($cfg['cloud_project_id'] ?? null) && $this->nonEmpty($cfg['redirect_uri'] ?? null),
            'linkedin' => $this->nonEmpty($cfg['client_id'] ?? null) && $this->nonEmpty($cfg['client_secret'] ?? null) && $this->nonEmpty($cfg['redirect_uri'] ?? null),
            default => false,
        };
    }

    private function nonEmpty(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
