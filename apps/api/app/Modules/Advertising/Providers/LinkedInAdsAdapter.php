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
 * Official LinkedIn Marketing API adapter (pinned version 202611 + X-Restli-Protocol-Version: 2.0.0).
 * Native hierarchy: Sponsored Account -> Campaign Group -> Campaign -> Creative.
 * Billing API is NOT offered by LinkedIn; Lead Sync API requires separate approval.
 */
final class LinkedInAdsAdapter implements AdvertisingProviderAdapter
{
    public function providerKey(): string
    {
        return 'linkedin';
    }

    public function apiVersion(): string
    {
        return (string) config('advertising.providers.linkedin.api_version', '202611');
    }

    public function isConfigured(): bool
    {
        $clientId = config('advertising.providers.linkedin.client_id');
        $secret = config('advertising.providers.linkedin.client_secret');
        $redirect = config('advertising.providers.linkedin.redirect_uri');

        return is_string($clientId) && $clientId !== ''
            && is_string($secret) && $secret !== ''
            && is_string($redirect) && $redirect !== '';
    }

    public function buildAuthorizationUrl(Workspace $workspace, string $state, ?string $codeChallenge = null): string
    {
        $scopes = ['r_ads', 'rw_ads', 'r_ads_reporting'];
        if ((bool) config('advertising.providers.linkedin.lead_sync_approved', false)) {
            $scopes[] = 'r_marketing_leadgen_automation';
        }

        $params = [
            'response_type' => 'code',
            'client_id' => (string) config('advertising.providers.linkedin.client_id'),
            'redirect_uri' => (string) config('advertising.providers.linkedin.redirect_uri'),
            'state' => $state,
            'scope' => implode(' ', $scopes),
        ];

        return 'https://www.linkedin.com/oauth/v2/authorization?'.http_build_query($params);
    }

    public function exchangeCode(string $code, ?string $codeVerifier = null): array
    {
        $res = Http::timeout(15)->asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => (string) config('advertising.providers.linkedin.redirect_uri'),
            'client_id' => (string) config('advertising.providers.linkedin.client_id'),
            'client_secret' => (string) config('advertising.providers.linkedin.client_secret'),
        ]);
        if (! $res->successful()) {
            throw new ApiException('advertising.oauth_failed', 'LinkedIn OAuth token exchange failed.', 502);
        }

        $token = $res->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new ApiException('advertising.oauth_failed', 'LinkedIn did not return an access token.', 502);
        }

        $expires = $res->json('expires_in');
        $scopes = ['r_ads', 'rw_ads', 'r_ads_reporting'];
        if ((bool) config('advertising.providers.linkedin.lead_sync_approved', false)) {
            $scopes[] = 'r_marketing_leadgen_automation';
        }

        return [
            'access_token' => $token,
            'refresh_token' => null,
            'expires_in' => is_numeric($expires) ? (int) $expires : null,
            'scopes' => $scopes,
            'external_user_id' => null,
        ];
    }

    public function discoverAccounts(string $accessToken): array
    {
        $res = Http::timeout(15)
            ->withHeaders($this->headers($accessToken))
            ->get('https://api.linkedin.com/rest/adAccounts?q=search');
        if (! $res->successful()) {
            throw new ApiException('advertising.provider_error', 'Failed to discover LinkedIn Sponsored Accounts.', 502);
        }

        $out = [];
        /** @var mixed $rows */
        $rows = $res->json('elements');
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $id = (string) ($row['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $status = strtoupper((string) ($row['status'] ?? 'ACTIVE'));
                $out[] = [
                    'external_account_id' => $id,
                    'name' => (string) ($row['name'] ?? "LinkedIn Account {$id}"),
                    'currency' => strtoupper((string) ($row['currency'] ?? 'USD')),
                    'timezone' => 'UTC',
                    'status' => $status === 'ACTIVE' ? 'active' : 'restricted',
                    'billing_status' => null,
                    'metadata' => ['status' => $status, 'urn' => "urn:li:sponsoredAccount:{$id}"],
                ];
            }
        }

        return $out;
    }

    public function discoverCapabilities(AdvertisingAccount $account): array
    {
        $leadSyncApproved = (bool) config('advertising.providers.linkedin.lead_sync_approved', false);

        return [
            ['api_product' => 'advertising_api', 'resource_type' => 'campaign_group', 'operation' => 'read', 'state' => CapabilityState::Available, 'required_permission' => 'r_ads', 'restriction_reason' => null],
            ['api_product' => 'advertising_api', 'resource_type' => 'campaign', 'operation' => 'write', 'state' => CapabilityState::Available, 'required_permission' => 'rw_ads', 'restriction_reason' => 'Created PAUSED; requires LinkedIn-Version header (pinned 202611).'],
            ['api_product' => 'lead_sync_api', 'resource_type' => 'lead_form_responses', 'operation' => 'read', 'state' => $leadSyncApproved ? CapabilityState::Available : CapabilityState::RequiresApproval, 'required_permission' => 'r_marketing_leadgen_automation', 'restriction_reason' => $leadSyncApproved ? null : 'Lead Sync API requires separate Standard-tier approval.'],
            ['api_product' => 'billing_api', 'resource_type' => 'billing_method', 'operation' => 'write', 'state' => CapabilityState::Unavailable, 'required_permission' => null, 'restriction_reason' => 'LinkedIn does not offer a Billing API; manage billing in Campaign Manager only.'],
        ];
    }

    public function validateCampaign(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): array
    {
        $warnings = ['LinkedIn uses Sponsored Account → Campaign Group → Campaign → Creative hierarchy.'];
        $errors = [];
        if ($campaign->daily_budget_minor !== null && $campaign->daily_budget_minor < 1000) {
            $errors[] = 'LinkedIn campaigns typically require a minimum daily budget of 10.00 in account currency.';
        }

        return ['valid' => $errors === [], 'errors' => $errors, 'warnings' => $warnings];
    }

    public function createCampaignPaused(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): array
    {
        $payload = [
            'account' => "urn:li:sponsoredAccount:{$account->external_account_id}",
            'name' => $campaign->name,
            'objectiveType' => $campaign->objective,
            'type' => $campaign->campaign_type,
            // Non-negotiable: always create in PAUSED state.
            'status' => 'PAUSED',
        ];
        if ($campaign->daily_budget_minor !== null) {
            $payload['dailyBudget'] = [
                'currencyCode' => $campaign->currency,
                'amount' => number_format($campaign->daily_budget_minor / 100, 2, '.', ''),
            ];
        }

        try {
            $res = Http::timeout(15)
                ->withHeaders($this->headers((string) $connection->access_token_encrypted))
                ->post("https://api.linkedin.com/rest/adAccounts/{$account->external_account_id}/adCampaigns", $payload);
        } catch (ConnectionException $e) {
            throw new AmbiguousProviderOutcomeException('LinkedIn campaign creation timed out; outcome unknown.', 0, $e);
        }

        if (! $res->successful()) {
            $msg = (string) ($res->json('message') ?? 'LinkedIn campaign creation failed.');
            throw new ApiException('advertising.provider_error', $msg, 502);
        }

        $extId = (string) ($res->header('x-restli-id') ?: $res->json('id') ?? '');
        if ($extId === '') {
            throw new AmbiguousProviderOutcomeException('LinkedIn returned no campaign id; reconcile before retrying.');
        }

        return [
            'external_campaign_id' => $extId,
            'provider_status' => 'PAUSED',
            'native_metadata' => ['linkedin_version' => $this->apiVersion(), 'hierarchy' => 'account_group_campaign_creative'],
        ];
    }

    public function setCampaignStatus(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign, string $targetStatus): array
    {
        $liStatus = $targetStatus === 'active' ? 'ACTIVE' : 'PAUSED';
        try {
            $res = Http::timeout(15)
                ->withHeaders($this->headers((string) $connection->access_token_encrypted))
                ->post("https://api.linkedin.com/rest/adAccounts/{$account->external_account_id}/adCampaigns/{$campaign->external_campaign_id}", [
                    'patch' => ['$set' => ['status' => $liStatus]],
                ]);
        } catch (ConnectionException $e) {
            throw new AmbiguousProviderOutcomeException('LinkedIn status update timed out; outcome unknown.', 0, $e);
        }

        if (! $res->successful()) {
            $msg = (string) ($res->json('message') ?? 'LinkedIn status update failed.');
            throw new ApiException('advertising.provider_error', $msg, 502);
        }

        return ['provider_status' => $liStatus];
    }

    public function findCampaignForReconciliation(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): ?array
    {
        $res = Http::timeout(15)
            ->withHeaders($this->headers((string) $connection->access_token_encrypted))
            ->get("https://api.linkedin.com/rest/adAccounts/{$account->external_account_id}/adCampaigns?q=search");
        if (! $res->successful()) {
            return null;
        }

        /** @var mixed $rows */
        $rows = $res->json('elements');
        if (! is_array($rows)) {
            return null;
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (string) ($row['id'] ?? '');
            $name = (string) ($row['name'] ?? '');
            if (($campaign->external_campaign_id !== null && $id === $campaign->external_campaign_id) || $name === $campaign->name) {
                $ps = strtoupper((string) ($row['status'] ?? 'PAUSED'));

                return [
                    'external_campaign_id' => $id,
                    'name' => $name,
                    'status' => $ps === 'ACTIVE' ? 'active' : 'paused',
                    'provider_status' => $ps,
                    'native_metadata' => ['linkedin_version' => $this->apiVersion()],
                ];
            }
        }

        return null;
    }

    public function syncCampaigns(AdvertisingConnection $connection, AdvertisingAccount $account): array
    {
        $token = (string) $connection->access_token_encrypted;
        $groupsById = $this->fetchCampaignGroups($token, $account->external_account_id);

        $res = Http::timeout(20)
            ->withHeaders($this->headers($token))
            ->get("https://api.linkedin.com/rest/adAccounts/{$account->external_account_id}/adCampaigns?q=search");
        if (! $res->successful()) {
            throw new ApiException('advertising.provider_error', 'Failed to sync LinkedIn campaigns.', 502);
        }

        $out = [];
        /** @var mixed $rows */
        $rows = $res->json('elements');
        if (! is_array($rows)) {
            return $out;
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $extId = (string) ($row['id'] ?? '');
            if ($extId === '') {
                continue;
            }
            $ps = strtoupper((string) ($row['status'] ?? 'PAUSED'));
            $groupUrn = (string) ($row['campaignGroup'] ?? '');
            $groupId = str_contains($groupUrn, ':') ? (string) substr($groupUrn, (int) strrpos($groupUrn, ':') + 1) : '';
            $daily = null;
            if (is_array($row['dailyBudget'] ?? null) && is_numeric($row['dailyBudget']['amount'] ?? null)) {
                $daily = (int) round(((float) $row['dailyBudget']['amount']) * 100);
            }

            $item = [
                'external_campaign_id' => $extId,
                'name' => (string) ($row['name'] ?? $extId),
                'campaign_type' => strtoupper((string) ($row['type'] ?? 'SPONSORED_UPDATES')),
                'objective' => strtoupper((string) ($row['objectiveType'] ?? 'LEAD_GENERATION')),
                'status' => $ps === 'ACTIVE' ? 'active' : 'paused',
                'provider_status' => $ps,
                'currency' => $account->currency,
                'daily_budget_minor' => $daily,
                'lifetime_budget_minor' => null,
                'native_metadata' => [
                    'linkedin_version' => $this->apiVersion(),
                    'campaign_group_urn' => $groupUrn !== '' ? $groupUrn : null,
                ],
            ];
            if ($groupId !== '' && isset($groupsById[$groupId])) {
                $item['campaign_group'] = $groupsById[$groupId];
            }

            $out[] = $item;
        }

        return $out;
    }

    /** @return array<string, array{external_id: string, name: string, status: string, total_budget_minor: int|null, native_metadata: array<string, mixed>}> */
    private function fetchCampaignGroups(string $token, string $accountId): array
    {
        $res = Http::timeout(15)
            ->withHeaders($this->headers($token))
            ->get("https://api.linkedin.com/rest/adAccounts/{$accountId}/adCampaignGroups?q=search");
        if (! $res->successful()) {
            return [];
        }

        $out = [];
        /** @var mixed $rows */
        $rows = $res->json('elements');
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $id = (string) ($row['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $total = null;
                if (is_array($row['totalBudget'] ?? null) && is_numeric($row['totalBudget']['amount'] ?? null)) {
                    $total = (int) round(((float) $row['totalBudget']['amount']) * 100);
                }
                $out[$id] = [
                    'external_id' => $id,
                    'name' => (string) ($row['name'] ?? "Campaign Group {$id}"),
                    'status' => strtolower((string) ($row['status'] ?? 'paused')),
                    'total_budget_minor' => $total,
                    'native_metadata' => ['linkedin_version' => $this->apiVersion()],
                ];
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    private function headers(string $accessToken): array
    {
        return [
            'Authorization' => "Bearer {$accessToken}",
            'LinkedIn-Version' => $this->apiVersion(),
            'X-Restli-Protocol-Version' => '2.0.0',
            'Content-Type' => 'application/json',
        ];
    }
}
