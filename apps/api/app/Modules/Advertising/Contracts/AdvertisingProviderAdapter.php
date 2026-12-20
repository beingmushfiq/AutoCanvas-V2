<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Contracts;

use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingCampaign;
use App\Modules\Advertising\Domain\AdvertisingConnection;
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
     * Exchange an OAuth authorization code (with optional PKCE verifier) for tokens.
     *
     * @return array{access_token: string, refresh_token: string|null, expires_in: int|null, scopes: list<string>, external_user_id: string|null}
     */
    public function exchangeCode(string $code, ?string $codeVerifier = null): array;

    /**
     * Discover real authorized advertiser accounts.
     *
     * @return list<array{external_account_id: string, name: string, currency: string, timezone: string, status: string, billing_status: string|null, metadata: array<string, mixed>}>
     */
    public function discoverAccounts(string $accessToken): array;

    /**
     * Discover verified capability states for a connected advertiser account.
     *
     * @return list<array{api_product: string, resource_type: string, operation: string, state: CapabilityState, required_permission: string|null, restriction_reason: string|null}>
     */
    public function discoverCapabilities(AdvertisingAccount $account): array;

    /**
     * Run provider-side preflight validation without activating delivery.
     *
     * @return array{valid: bool, errors: list<string>, warnings: list<string>}
     */
    public function validateCampaign(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): array;

    /**
     * Create a campaign on the provider ALWAYS in a PAUSED non-delivering state.
     *
     * @return array{external_campaign_id: string, provider_status: string, native_metadata: array<string, mixed>}
     *
     * @throws AmbiguousProviderOutcomeException
     */
    public function createCampaignPaused(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): array;

    /**
     * Transition a campaign's delivery status (active or paused).
     *
     * @return array{provider_status: string}
     *
     * @throws AmbiguousProviderOutcomeException
     */
    public function setCampaignStatus(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign, string $targetStatus): array;

    /**
     * Look up an existing campaign by external ID or exact name for reconciliation.
     *
     * @return array{external_campaign_id: string, name: string, status: string, provider_status: string, native_metadata: array<string, mixed>}|null
     */
    public function findCampaignForReconciliation(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): ?array;

    /**
     * Pull campaigns and native child structures (Meta ad sets; Google ad groups & Performance Max asset groups).
     *
     * @return list<array{external_campaign_id: string, name: string, campaign_type: string, objective: string, status: string, provider_status: string, currency: string, daily_budget_minor: int|null, lifetime_budget_minor: int|null, native_metadata: array<string, mixed>, ad_sets?: list<array{external_id: string, name: string, status: string, daily_budget_minor: int|null, native_metadata: array<string, mixed>}>, ad_groups?: list<array{external_id: string, name: string, status: string, daily_budget_minor: int|null, native_metadata: array<string, mixed>}>, asset_groups?: list<array{external_id: string, name: string, status: string, native_metadata: array<string, mixed>}>, campaign_group?: array{external_id: string, name: string, status: string, total_budget_minor: int|null, native_metadata: array<string, mixed>}}>
     */
    public function syncCampaigns(AdvertisingConnection $connection, AdvertisingAccount $account): array;
}
