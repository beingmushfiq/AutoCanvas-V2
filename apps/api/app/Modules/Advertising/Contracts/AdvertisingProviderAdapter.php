<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Contracts;

use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Tenancy\Domain\Workspace;

/**
 * Normalized contract implemented by every real advertising provider adapter
 * (Meta v27.0, Google Ads v26, TikTok Smart+, LinkedIn 202611).
 *
 * No adapter may fabricate accounts, metrics, or capabilities.
 */
interface AdvertisingProviderAdapter
{
    public function providerKey(): string;

    public function apiVersion(): string;

    public function isConfigured(): bool;

    /** Build an official OAuth authorization URL with validated state (and PKCE where supported). */
    public function buildAuthorizationUrl(Workspace $workspace, string $state, ?string $codeChallenge = null): string;

    /**
     * Discover verified capability states for a connected advertiser account.
     *
     * @return list<array{api_product: string, resource_type: string, operation: string, state: CapabilityState, required_permission: string|null, restriction_reason: string|null}>
     */
    public function discoverCapabilities(AdvertisingAccount $account): array;
}
