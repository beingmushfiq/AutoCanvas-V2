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
 * Official Google Ads API adapter (pinned v26).
 * Uses Google Cloud Project-level access (no deprecated developer-token header post-Sept 9, 2026).
 * Preserves native structures: Ad Groups (Search/Display/Demand Gen) vs Asset Groups (Performance Max).
 */
final class GoogleAdsAdapter implements AdvertisingProviderAdapter
{
    public function providerKey(): string
    {
        return 'google';
    }

    public function apiVersion(): string
    {
        return (string) config('advertising.providers.google.api_version', 'v26');
    }

    public function isConfigured(): bool
    {
        $clientId = config('advertising.providers.google.client_id');
        $secret = config('advertising.providers.google.client_secret');
        $project = config('advertising.providers.google.cloud_project_id');
        $redirect = config('advertising.providers.google.redirect_uri');

        return is_string($clientId) && $clientId !== ''
            && is_string($secret) && $secret !== ''
            && is_string($project) && $project !== ''
            && is_string($redirect) && $redirect !== '';
    }

    public function buildAuthorizationUrl(Workspace $workspace, string $state, ?string $codeChallenge = null): string
    {
        $params = [
            'client_id' => (string) config('advertising.providers.google.client_id'),
            'redirect_uri' => (string) config('advertising.providers.google.redirect_uri'),
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/adwords',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ];
        if ($codeChallenge !== null && $codeChallenge !== '') {
            $params['code_challenge'] = $codeChallenge;
            $params['code_challenge_method'] = 'S256';
        }

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params);
    }

    public function exchangeCode(string $code, ?string $codeVerifier = null): array
    {
        $params = [
            'client_id' => (string) config('advertising.providers.google.client_id'),
            'client_secret' => (string) config('advertising.providers.google.client_secret'),
            'redirect_uri' => (string) config('advertising.providers.google.redirect_uri'),
            'grant_type' => 'authorization_code',
            'code' => $code,
        ];
        if ($codeVerifier !== null && $codeVerifier !== '') {
            $params['code_verifier'] = $codeVerifier;
        }

        $res = Http::timeout(15)->asForm()->post('https://oauth2.googleapis.com/token', $params);
        if (! $res->successful()) {
            throw new ApiException('advertising.oauth_failed', 'Google Ads OAuth token exchange failed.', 502);
        }

        $token = $res->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new ApiException('advertising.oauth_failed', 'Google did not return an access token.', 502);
        }

        $refresh = $res->json('refresh_token');
        $expires = $res->json('expires_in');

        return [
            'access_token' => $token,
            'refresh_token' => is_string($refresh) ? $refresh : null,
            'expires_in' => is_numeric($expires) ? (int) $expires : null,
            'scopes' => ['https://www.googleapis.com/auth/adwords'],
            'external_user_id' => null,
        ];
    }

    public function discoverAccounts(string $accessToken): array
    {
        $res = Http::timeout(15)->withHeaders($this->headers($accessToken))
            ->get($this->url('/customers:listAccessibleCustomers'));
        if (! $res->successful()) {
            throw new ApiException('advertising.provider_error', 'Failed to list accessible Google Ads customers.', 502);
        }

        $out = [];
        /** @var mixed $names */
        $names = $res->json('resourceNames');
        if (is_array($names)) {
            foreach ($names as $resourceName) {
                if (! is_string($resourceName)) {
                    continue;
                }
                $customerId = str_replace('customers/', '', $resourceName);
                if ($customerId === '') {
                    continue;
                }
                $out[] = [
                    'external_account_id' => $customerId,
                    'name' => "Google Ads {$customerId}",
                    'currency' => 'USD',
                    'timezone' => 'UTC',
                    'status' => 'active',
                    'billing_status' => null,
                    'metadata' => ['resource_name' => $resourceName, 'cloud_project_id' => (string) config('advertising.providers.google.cloud_project_id')],
                ];
            }
        }

        return $out;
    }

    public function discoverCapabilities(AdvertisingAccount $account): array
    {
        return [
            ['api_product' => 'google_ads_api', 'resource_type' => 'campaign', 'operation' => 'read', 'state' => CapabilityState::Available, 'required_permission' => 'adwords', 'restriction_reason' => 'Uses Google Cloud Project-level API access (legacy developer tokens sunset Sept 9, 2026).'],
            ['api_product' => 'google_ads_api', 'resource_type' => 'search_campaign', 'operation' => 'write', 'state' => CapabilityState::Available, 'required_permission' => 'adwords', 'restriction_reason' => 'Created PAUSED; uses Ad Groups and Keywords.'],
            ['api_product' => 'google_ads_api', 'resource_type' => 'performance_max', 'operation' => 'write', 'state' => CapabilityState::Limited, 'required_permission' => 'adwords', 'restriction_reason' => 'Uses Asset Groups rather than conventional Ad Groups.'],
            ['api_product' => 'data_manager_api', 'resource_type' => 'offline_conversion', 'operation' => 'write', 'state' => CapabilityState::RequiresAccountSetup, 'required_permission' => 'adwords', 'restriction_reason' => 'New offline/first-party conversion workflows target Google Data Manager API.'],
            ['api_product' => 'google_ads_api', 'resource_type' => 'billing_method', 'operation' => 'write', 'state' => CapabilityState::Unavailable, 'required_permission' => null, 'restriction_reason' => 'Account billing is managed inside Google Ads UI.'],
        ];
    }

    public function validateCampaign(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): array
    {
        $res = Http::timeout(15)
            ->withHeaders($this->headers((string) $connection->access_token_encrypted))
            ->post($this->url("/customers/{$account->external_account_id}/campaigns:mutate"), [
                'operations' => [['create' => $this->campaignCreatePayload($account, $campaign)]],
                'validateOnly' => true,
            ]);

        if ($res->successful()) {
            return ['valid' => true, 'errors' => [], 'warnings' => []];
        }

        $msg = (string) ($res->json('error.message') ?? 'Google Ads preflight validation failed.');

        return ['valid' => false, 'errors' => [$msg], 'warnings' => []];
    }

    public function createCampaignPaused(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): array
    {
        try {
            $res = Http::timeout(15)
                ->withHeaders($this->headers((string) $connection->access_token_encrypted))
                ->post($this->url("/customers/{$account->external_account_id}/campaigns:mutate"), [
                    'operations' => [['create' => $this->campaignCreatePayload($account, $campaign)]],
                ]);
        } catch (ConnectionException $e) {
            throw new AmbiguousProviderOutcomeException('Google Ads campaign creation timed out; outcome unknown.', 0, $e);
        }

        if (! $res->successful()) {
            $msg = (string) ($res->json('error.message') ?? 'Google Ads campaign creation failed.');
            throw new ApiException('advertising.provider_error', $msg, 502);
        }

        $resourceName = (string) ($res->json('results.0.resourceName') ?? '');
        if ($resourceName === '') {
            throw new AmbiguousProviderOutcomeException('Google Ads returned no resourceName; reconcile before retrying.');
        }

        $parts = explode('/', $resourceName);
        $extId = end($parts);

        return [
            'external_campaign_id' => $extId,
            'provider_status' => 'PAUSED',
            'native_metadata' => [
                'api_version' => $this->apiVersion(),
                'resource_name' => $resourceName,
                'structure' => $campaign->campaign_type === 'PERFORMANCE_MAX' ? 'asset_groups' : 'ad_groups',
            ],
        ];
    }

    public function setCampaignStatus(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign, string $targetStatus): array
    {
        $googleStatus = $targetStatus === 'active' ? 'ENABLED' : 'PAUSED';
        $resourceName = "customers/{$account->external_account_id}/campaigns/{$campaign->external_campaign_id}";

        try {
            $res = Http::timeout(15)
                ->withHeaders($this->headers((string) $connection->access_token_encrypted))
                ->post($this->url("/customers/{$account->external_account_id}/campaigns:mutate"), [
                    'operations' => [[
                        'updateMask' => 'status',
                        'update' => ['resourceName' => $resourceName, 'status' => $googleStatus],
                    ]],
                ]);
        } catch (ConnectionException $e) {
            throw new AmbiguousProviderOutcomeException('Google Ads status update timed out; outcome unknown.', 0, $e);
        }

        if (! $res->successful()) {
            $msg = (string) ($res->json('error.message') ?? 'Google Ads status update failed.');
            throw new ApiException('advertising.provider_error', $msg, 502);
        }

        return ['provider_status' => $googleStatus];
    }

    public function findCampaignForReconciliation(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): ?array
    {
        $escapedName = str_replace("'", "\\'", $campaign->name);
        $query = "SELECT campaign.id, campaign.name, campaign.status, campaign.advertising_channel_type FROM campaign WHERE campaign.name = '{$escapedName}' LIMIT 1";

        $res = Http::timeout(15)
            ->withHeaders($this->headers((string) $connection->access_token_encrypted))
            ->post($this->url("/customers/{$account->external_account_id}/googleAds:search"), ['query' => $query]);

        if (! $res->successful()) {
            return null;
        }

        /** @var mixed $row */
        $row = $res->json('results.0.campaign');
        if (! is_array($row)) {
            return null;
        }

        $ps = strtoupper((string) ($row['status'] ?? 'PAUSED'));

        return [
            'external_campaign_id' => (string) ($row['id'] ?? ''),
            'name' => (string) ($row['name'] ?? $campaign->name),
            'status' => $ps === 'ENABLED' ? 'active' : 'paused',
            'provider_status' => $ps,
            'native_metadata' => ['advertising_channel_type' => $row['advertisingChannelType'] ?? null],
        ];
    }

    public function syncCampaigns(AdvertisingConnection $connection, AdvertisingAccount $account): array
    {
        $token = (string) $connection->access_token_encrypted;
        $query = 'SELECT campaign.id, campaign.name, campaign.status, campaign.advertising_channel_type FROM campaign';
        $res = Http::timeout(20)
            ->withHeaders($this->headers($token))
            ->post($this->url("/customers/{$account->external_account_id}/googleAds:search"), ['query' => $query]);

        if (! $res->successful()) {
            throw new ApiException('advertising.provider_error', 'Failed to sync Google Ads campaigns.', 502);
        }

        $out = [];
        /** @var mixed $results */
        $results = $res->json('results');
        if (! is_array($results)) {
            return $out;
        }

        foreach ($results as $entry) {
            if (! is_array($entry) || ! is_array($entry['campaign'] ?? null)) {
                continue;
            }
            $c = $entry['campaign'];
            $extId = (string) ($c['id'] ?? '');
            if ($extId === '') {
                continue;
            }
            $ps = strtoupper((string) ($c['status'] ?? 'PAUSED'));
            $channelType = strtoupper((string) ($c['advertisingChannelType'] ?? 'SEARCH'));

            $item = [
                'external_campaign_id' => $extId,
                'name' => (string) ($c['name'] ?? $extId),
                'campaign_type' => $channelType,
                'objective' => $channelType,
                'status' => $ps === 'ENABLED' ? 'active' : 'paused',
                'provider_status' => $ps,
                'currency' => $account->currency,
                'daily_budget_minor' => null,
                'lifetime_budget_minor' => null,
                'native_metadata' => ['advertising_channel_type' => $channelType],
            ];

            if ($channelType === 'PERFORMANCE_MAX') {
                $item['asset_groups'] = $this->fetchAssetGroups($token, $account->external_account_id, $extId);
            } else {
                $item['ad_groups'] = $this->fetchAdGroups($token, $account->external_account_id, $extId);
            }

            $out[] = $item;
        }

        return $out;
    }

    /** @return list<array{external_id: string, name: string, status: string, daily_budget_minor: int|null, native_metadata: array<string, mixed>}> */
    private function fetchAdGroups(string $token, string $customerId, string $campaignId): array
    {
        $query = "SELECT ad_group.id, ad_group.name, ad_group.status FROM ad_group WHERE campaign.id = {$campaignId}";
        $res = Http::timeout(15)->withHeaders($this->headers($token))
            ->post($this->url("/customers/{$customerId}/googleAds:search"), ['query' => $query]);
        if (! $res->successful()) {
            return [];
        }

        $out = [];
        /** @var mixed $results */
        $results = $res->json('results');
        if (is_array($results)) {
            foreach ($results as $entry) {
                if (! is_array($entry) || ! is_array($entry['adGroup'] ?? null)) {
                    continue;
                }
                $ag = $entry['adGroup'];
                $out[] = [
                    'external_id' => (string) ($ag['id'] ?? ''),
                    'name' => (string) ($ag['name'] ?? ''),
                    'status' => strtolower((string) ($ag['status'] ?? 'paused')),
                    'daily_budget_minor' => null,
                    'native_metadata' => [],
                ];
            }
        }

        return $out;
    }

    /** @return list<array{external_id: string, name: string, status: string, native_metadata: array<string, mixed>}> */
    private function fetchAssetGroups(string $token, string $customerId, string $campaignId): array
    {
        $query = "SELECT asset_group.id, asset_group.name, asset_group.status FROM asset_group WHERE campaign.id = {$campaignId}";
        $res = Http::timeout(15)->withHeaders($this->headers($token))
            ->post($this->url("/customers/{$customerId}/googleAds:search"), ['query' => $query]);
        if (! $res->successful()) {
            return [];
        }

        $out = [];
        /** @var mixed $results */
        $results = $res->json('results');
        if (is_array($results)) {
            foreach ($results as $entry) {
                if (! is_array($entry) || ! is_array($entry['assetGroup'] ?? null)) {
                    continue;
                }
                $ag = $entry['assetGroup'];
                $out[] = [
                    'external_id' => (string) ($ag['id'] ?? ''),
                    'name' => (string) ($ag['name'] ?? ''),
                    'status' => strtolower((string) ($ag['status'] ?? 'paused')),
                    'native_metadata' => ['structure' => 'performance_max_asset_group'],
                ];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function campaignCreatePayload(AdvertisingAccount $account, AdvertisingCampaign $campaign): array
    {
        return [
            'name' => $campaign->name,
            'advertisingChannelType' => $campaign->campaign_type,
            // Non-negotiable: always create in PAUSED state.
            'status' => 'PAUSED',
            'campaignBudget' => "customers/{$account->external_account_id}/campaignBudgets/pending",
        ];
    }

    /** @return array<string, string> */
    private function headers(string $accessToken): array
    {
        $projectId = (string) config('advertising.providers.google.cloud_project_id', '');

        return array_filter([
            'Authorization' => "Bearer {$accessToken}",
            'Content-Type' => 'application/json',
            // Post-Sept 9, 2026: Cloud Project-level access (no legacy developer-token header).
            'x-goog-user-project' => $projectId !== '' ? $projectId : null,
        ], static fn (?string $v): bool => $v !== null);
    }

    private function url(string $path): string
    {
        return "https://googleads.googleapis.com/{$this->apiVersion()}{$path}";
    }
}
