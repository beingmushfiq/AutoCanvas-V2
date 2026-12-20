<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Providers;

use App\Modules\Advertising\Contracts\AdvertisingProviderAdapter;
use App\Modules\Advertising\Contracts\AmbiguousProviderOutcomeException;
use App\Modules\Advertising\Contracts\CapabilityState;
use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingCampaign;
use App\Modules\Advertising\Domain\AdvertisingConnection;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Official TikTok Marketing API adapter.
 *
 * Ahead of the Jan 1, 2027 sunset, non-Search Sales, App Promotion, and Lead Generation
 * campaigns MUST route strictly to Upgraded Smart+ endpoints (/smart_plus/campaign/create/).
 */
final class TikTokAdsAdapter implements AdvertisingProviderAdapter
{
    private const SMART_PLUS_OBJECTIVES = ['SALES', 'PRODUCT_SALES', 'APP_PROMOTION', 'LEAD_GENERATION'];

    public function providerKey(): string
    {
        return 'tiktok';
    }

    public function apiVersion(): string
    {
        return (string) config('advertising.providers.tiktok.api_version', 'v1.3 / Smart+');
    }

    public function isConfigured(): bool
    {
        $appId = config('advertising.providers.tiktok.app_id');
        $secret = config('advertising.providers.tiktok.app_secret');
        $redirect = config('advertising.providers.tiktok.redirect_uri');

        return is_string($appId) && $appId !== ''
            && is_string($secret) && $secret !== ''
            && is_string($redirect) && $redirect !== '';
    }

    public function requiresSmartPlus(AdvertisingCampaign $campaign): bool
    {
        if (str_contains(strtoupper($campaign->campaign_type), 'SEARCH')) {
            return false;
        }

        return in_array(strtoupper($campaign->objective), self::SMART_PLUS_OBJECTIVES, true);
    }

    public function buildAuthorizationUrl(Workspace $workspace, string $state, ?string $codeChallenge = null): string
    {
        $params = [
            'app_id' => (string) config('advertising.providers.tiktok.app_id'),
            'redirect_uri' => (string) config('advertising.providers.tiktok.redirect_uri'),
            'state' => $state,
        ];

        return 'https://business-api.tiktok.com/portal/auth?'.http_build_query($params);
    }

    public function exchangeCode(string $code, ?string $codeVerifier = null): array
    {
        $res = Http::timeout(15)->post($this->url('/oauth2/access_token/'), [
            'app_id' => (string) config('advertising.providers.tiktok.app_id'),
            'secret' => (string) config('advertising.providers.tiktok.app_secret'),
            'auth_code' => $code,
        ]);
        if (! $res->successful() || (int) $res->json('code') !== 0) {
            throw new ApiException('advertising.oauth_failed', 'TikTok OAuth token exchange failed.', 502);
        }

        $token = $res->json('data.access_token');
        if (! is_string($token) || $token === '') {
            throw new ApiException('advertising.oauth_failed', 'TikTok did not return an access token.', 502);
        }

        return [
            'access_token' => $token,
            'refresh_token' => null,
            'expires_in' => null,
            'scopes' => ['ads.read', 'ads.write'],
            'external_user_id' => null,
        ];
    }

    public function discoverAccounts(string $accessToken): array
    {
        $res = Http::timeout(15)
            ->withHeaders(['Access-Token' => $accessToken])
            ->get($this->url('/oauth2/advertiser/get/'), [
                'app_id' => (string) config('advertising.providers.tiktok.app_id'),
                'secret' => (string) config('advertising.providers.tiktok.app_secret'),
            ]);
        if (! $res->successful() || (int) $res->json('code') !== 0) {
            throw new ApiException('advertising.provider_error', 'Failed to discover TikTok advertiser accounts.', 502);
        }

        $out = [];
        /** @var mixed $rows */
        $rows = $res->json('data.list');
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $advId = (string) ($row['advertiser_id'] ?? '');
                if ($advId === '') {
                    continue;
                }
                $out[] = [
                    'external_account_id' => $advId,
                    'name' => (string) ($row['advertiser_name'] ?? "TikTok {$advId}"),
                    'currency' => strtoupper((string) ($row['currency'] ?? 'USD')),
                    'timezone' => (string) ($row['timezone'] ?? 'UTC'),
                    'status' => 'active',
                    'billing_status' => null,
                    'metadata' => ['advertiser_id' => $advId],
                ];
            }
        }

        return $out;
    }

    public function discoverCapabilities(AdvertisingAccount $account): array
    {
        return [
            ['api_product' => 'marketing_api', 'resource_type' => 'smart_plus_campaign', 'operation' => 'write', 'state' => CapabilityState::Available, 'required_permission' => 'ads.write', 'restriction_reason' => 'Required for non-Search Sales, App Promotion, and Lead Generation ahead of Jan 1, 2027 sunset.'],
            ['api_product' => 'marketing_api', 'resource_type' => 'legacy_manual_sales_app_lead', 'operation' => 'write', 'state' => CapabilityState::Deprecated, 'required_permission' => 'ads.write', 'restriction_reason' => 'Legacy manual create/copy endpoints retire Jan 1, 2027; AutoCanvas routes strictly to Smart+.'],
            ['api_product' => 'marketing_api', 'resource_type' => 'spark_ads', 'operation' => 'write', 'state' => CapabilityState::RequiresAccountSetup, 'required_permission' => 'ads.write', 'restriction_reason' => 'Requires authorized organic TikTok post code.'],
            ['api_product' => 'marketing_api', 'resource_type' => 'billing_method', 'operation' => 'write', 'state' => CapabilityState::Unavailable, 'required_permission' => null, 'restriction_reason' => 'Billing is managed inside TikTok Business Center.'],
        ];
    }

    public function validateCampaign(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): array
    {
        $errors = [];
        $warnings = [];
        if ($this->requiresSmartPlus($campaign)) {
            $warnings[] = 'Routes via TikTok Upgraded Smart+ API (/smart_plus/campaign/create/) per Jan 1, 2027 migration requirement.';
        }
        if ($campaign->daily_budget_minor !== null && $campaign->daily_budget_minor < 2000) {
            $errors[] = 'TikTok campaigns typically require a minimum daily budget of 20.00 in account currency.';
        }

        return ['valid' => $errors === [], 'errors' => $errors, 'warnings' => $warnings];
    }

    public function createCampaignPaused(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): array
    {
        $useSmartPlus = $this->requiresSmartPlus($campaign);
        $endpoint = $useSmartPlus ? '/smart_plus/campaign/create/' : '/campaign/create/';

        $payload = [
            'advertiser_id' => $account->external_account_id,
            'campaign_name' => $campaign->name,
            'objective_type' => $campaign->objective,
            // Non-negotiable: always create in PAUSED/DISABLE state.
            'operation_status' => 'DISABLE',
            'budget_mode' => $campaign->daily_budget_minor !== null ? 'BUDGET_MODE_DAY' : 'BUDGET_MODE_INFINITE',
        ];
        if ($campaign->daily_budget_minor !== null) {
            $payload['budget'] = round($campaign->daily_budget_minor / 100, 2);
        }

        try {
            $res = Http::timeout(15)
                ->withHeaders(['Access-Token' => (string) $connection->access_token_encrypted])
                ->post($this->url($endpoint), $payload);
        } catch (ConnectionException $e) {
            throw new AmbiguousProviderOutcomeException('TikTok campaign creation timed out; outcome unknown.', 0, $e);
        }

        if (! $res->successful() || (int) $res->json('code') !== 0) {
            $msg = (string) ($res->json('message') ?? 'TikTok campaign creation failed.');
            throw new ApiException('advertising.provider_error', $msg, 502);
        }

        $extId = (string) ($res->json('data.campaign_id') ?? '');
        if ($extId === '') {
            throw new AmbiguousProviderOutcomeException('TikTok returned no campaign_id; reconcile before retrying.');
        }

        return [
            'external_campaign_id' => $extId,
            'provider_status' => 'DISABLE',
            'native_metadata' => [
                'endpoint' => $endpoint,
                'smart_plus' => $useSmartPlus,
            ],
        ];
    }

    public function setCampaignStatus(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign, string $targetStatus): array
    {
        $ttStatus = $targetStatus === 'active' ? 'ENABLE' : 'DISABLE';
        $isSmartPlus = (bool) ($campaign->native_metadata['smart_plus'] ?? $this->requiresSmartPlus($campaign));
        $endpoint = $isSmartPlus ? '/smart_plus/campaign/status/update/' : '/campaign/status/update/';

        try {
            $res = Http::timeout(15)
                ->withHeaders(['Access-Token' => (string) $connection->access_token_encrypted])
                ->post($this->url($endpoint), [
                    'advertiser_id' => $account->external_account_id,
                    'campaign_ids' => [$campaign->external_campaign_id],
                    'operation_status' => $ttStatus,
                ]);
        } catch (ConnectionException $e) {
            throw new AmbiguousProviderOutcomeException('TikTok status update timed out; outcome unknown.', 0, $e);
        }

        if (! $res->successful() || (int) $res->json('code') !== 0) {
            $msg = (string) ($res->json('message') ?? 'TikTok status update failed.');
            throw new ApiException('advertising.provider_error', $msg, 502);
        }

        return ['provider_status' => $ttStatus];
    }

    public function findCampaignForReconciliation(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): ?array
    {
        $res = Http::timeout(15)
            ->withHeaders(['Access-Token' => (string) $connection->access_token_encrypted])
            ->get($this->url('/smart_plus/campaign/get/'), [
                'advertiser_id' => $account->external_account_id,
            ]);
        if (! $res->successful() || (int) $res->json('code') !== 0) {
            return null;
        }

        /** @var mixed $rows */
        $rows = $res->json('data.list');
        if (! is_array($rows)) {
            return null;
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (string) ($row['campaign_id'] ?? '');
            $name = (string) ($row['campaign_name'] ?? '');
            if (($campaign->external_campaign_id !== null && $id === $campaign->external_campaign_id) || $name === $campaign->name) {
                $ps = strtoupper((string) ($row['operation_status'] ?? 'DISABLE'));

                return [
                    'external_campaign_id' => $id,
                    'name' => $name,
                    'status' => $ps === 'ENABLE' ? 'active' : 'paused',
                    'provider_status' => $ps,
                    'native_metadata' => ['smart_plus' => true],
                ];
            }
        }

        return null;
    }

    public function syncCampaigns(AdvertisingConnection $connection, AdvertisingAccount $account): array
    {
        $token = (string) $connection->access_token_encrypted;
        $res = Http::timeout(20)
            ->withHeaders(['Access-Token' => $token])
            ->get($this->url('/smart_plus/campaign/get/'), [
                'advertiser_id' => $account->external_account_id,
            ]);
        if (! $res->successful() || (int) $res->json('code') !== 0) {
            throw new ApiException('advertising.provider_error', 'Failed to sync TikTok Smart+ campaigns.', 502);
        }

        $out = [];
        /** @var mixed $rows */
        $rows = $res->json('data.list');
        if (! is_array($rows)) {
            return $out;
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $extId = (string) ($row['campaign_id'] ?? '');
            if ($extId === '') {
                continue;
            }
            $ps = strtoupper((string) ($row['operation_status'] ?? 'DISABLE'));
            $daily = isset($row['budget']) && is_numeric($row['budget']) ? (int) round(((float) $row['budget']) * 100) : null;

            $out[] = [
                'external_campaign_id' => $extId,
                'name' => (string) ($row['campaign_name'] ?? $extId),
                'campaign_type' => 'SMART_PLUS',
                'objective' => strtoupper((string) ($row['objective_type'] ?? 'LEAD_GENERATION')),
                'status' => $ps === 'ENABLE' ? 'active' : 'paused',
                'provider_status' => $ps,
                'currency' => $account->currency,
                'daily_budget_minor' => $daily,
                'lifetime_budget_minor' => null,
                'native_metadata' => ['smart_plus' => true, 'endpoint' => '/smart_plus/campaign/get/'],
                'ad_groups' => $this->fetchAdGroups($token, $account->external_account_id, $extId),
            ];
        }

        return $out;
    }

    /** @return list<array{external_id: string, name: string, status: string, daily_budget_minor: int|null, native_metadata: array<string, mixed>}> */
    private function fetchAdGroups(string $token, string $advertiserId, string $campaignId): array
    {
        $res = Http::timeout(15)
            ->withHeaders(['Access-Token' => $token])
            ->get($this->url('/smart_plus/adgroup/get/'), [
                'advertiser_id' => $advertiserId,
                'filtering' => json_encode(['campaign_ids' => [$campaignId]]),
            ]);
        if (! $res->successful() || (int) $res->json('code') !== 0) {
            return [];
        }

        $out = [];
        /** @var mixed $rows */
        $rows = $res->json('data.list');
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $id = (string) ($row['adgroup_id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $out[] = [
                    'external_id' => $id,
                    'name' => (string) ($row['adgroup_name'] ?? $id),
                    'status' => strtoupper((string) ($row['operation_status'] ?? 'DISABLE')) === 'ENABLE' ? 'active' : 'paused',
                    'daily_budget_minor' => isset($row['budget']) && is_numeric($row['budget']) ? (int) round(((float) $row['budget']) * 100) : null,
                    'native_metadata' => ['smart_plus' => true],
                ];
            }
        }

        return $out;
    }

    private function url(string $path): string
    {
        return "https://business-api.tiktok.com/open_api/v1.3{$path}";
    }
}
