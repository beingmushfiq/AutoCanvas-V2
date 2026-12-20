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
 * Official Meta Marketing API adapter (pinned v27.0).
 * Native hierarchy: Campaign -> Ad Set -> Ad -> Creative.
 */
final class MetaAdsAdapter implements AdvertisingProviderAdapter
{
    public function providerKey(): string
    {
        return 'meta';
    }

    public function apiVersion(): string
    {
        return (string) config('advertising.providers.meta.api_version', 'v27.0');
    }

    public function isConfigured(): bool
    {
        $appId = config('advertising.providers.meta.app_id');
        $secret = config('advertising.providers.meta.app_secret');
        $redirect = config('advertising.providers.meta.redirect_uri');

        return is_string($appId) && $appId !== ''
            && is_string($secret) && $secret !== ''
            && is_string($redirect) && $redirect !== '';
    }

    public function buildAuthorizationUrl(Workspace $workspace, string $state, ?string $codeChallenge = null): string
    {
        $version = $this->apiVersion();
        $params = [
            'client_id' => (string) config('advertising.providers.meta.app_id'),
            'redirect_uri' => (string) config('advertising.providers.meta.redirect_uri'),
            'state' => $state,
            'response_type' => 'code',
            'scope' => 'ads_management,ads_read,business_management',
        ];
        if ($codeChallenge !== null && $codeChallenge !== '') {
            $params['code_challenge'] = $codeChallenge;
            $params['code_challenge_method'] = 'S256';
        }

        return "https://www.facebook.com/{$version}/dialog/oauth?".http_build_query($params);
    }

    public function exchangeCode(string $code, ?string $codeVerifier = null): array
    {
        $params = [
            'client_id' => (string) config('advertising.providers.meta.app_id'),
            'client_secret' => (string) config('advertising.providers.meta.app_secret'),
            'redirect_uri' => (string) config('advertising.providers.meta.redirect_uri'),
            'code' => $code,
        ];
        if ($codeVerifier !== null && $codeVerifier !== '') {
            $params['code_verifier'] = $codeVerifier;
        }

        $res = Http::timeout(15)->get($this->url('/oauth/access_token'), $params);
        if (! $res->successful()) {
            throw new ApiException('advertising.oauth_failed', 'Meta OAuth token exchange failed.', 502);
        }

        $token = $res->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new ApiException('advertising.oauth_failed', 'Meta did not return an access token.', 502);
        }

        $expires = $res->json('expires_in');

        return [
            'access_token' => $token,
            'refresh_token' => null,
            'expires_in' => is_numeric($expires) ? (int) $expires : null,
            'scopes' => ['ads_management', 'ads_read', 'business_management'],
            'external_user_id' => null,
        ];
    }

    public function discoverAccounts(string $accessToken): array
    {
        $res = Http::timeout(15)->get($this->url('/me/adaccounts'), [
            'access_token' => $accessToken,
            'fields' => 'id,account_id,name,currency,timezone_name,account_status',
        ]);
        if (! $res->successful()) {
            throw new ApiException('advertising.provider_error', 'Failed to discover Meta ad accounts.', 502);
        }

        $out = [];
        /** @var mixed $rows */
        $rows = $res->json('data');
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $extId = (string) ($row['id'] ?? '');
                if ($extId === '') {
                    continue;
                }
                $statusCode = (int) ($row['account_status'] ?? 1);
                $out[] = [
                    'external_account_id' => $extId,
                    'name' => (string) ($row['name'] ?? $extId),
                    'currency' => strtoupper((string) ($row['currency'] ?? 'USD')),
                    'timezone' => (string) ($row['timezone_name'] ?? 'UTC'),
                    'status' => $statusCode === 1 ? 'active' : 'restricted',
                    'billing_status' => null,
                    'metadata' => ['account_status' => $statusCode],
                ];
            }
        }

        return $out;
    }

    public function discoverCapabilities(AdvertisingAccount $account): array
    {
        return [
            ['api_product' => 'marketing_api', 'resource_type' => 'campaign', 'operation' => 'read', 'state' => CapabilityState::Available, 'required_permission' => 'ads_read', 'restriction_reason' => null],
            ['api_product' => 'marketing_api', 'resource_type' => 'campaign', 'operation' => 'write', 'state' => CapabilityState::Available, 'required_permission' => 'ads_management', 'restriction_reason' => 'Created PAUSED by default; IG Explore Feed, Messenger Stories, and poll_spec removed in v26.0.'],
            ['api_product' => 'marketing_api', 'resource_type' => 'lookalike_audience', 'operation' => 'write', 'state' => CapabilityState::Limited, 'required_permission' => 'ads_management', 'restriction_reason' => 'v27.0 rejects country/location_spec inside lookalike_spec.'],
            ['api_product' => 'marketing_api', 'resource_type' => 'billing_method', 'operation' => 'write', 'state' => CapabilityState::Unavailable, 'required_permission' => null, 'restriction_reason' => 'Payment methods are managed in Meta Business Manager only.'],
        ];
    }

    public function validateCampaign(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): array
    {
        $payload = $this->campaignPayload($connection, $campaign) + [
            'execution_options' => json_encode(['validate_only']),
        ];

        $res = Http::timeout(15)->asForm()->post($this->url("/{$account->external_account_id}/campaigns"), $payload);
        if ($res->successful()) {
            return ['valid' => true, 'errors' => [], 'warnings' => []];
        }

        $msg = (string) ($res->json('error.error_user_msg') ?? $res->json('error.message') ?? 'Meta preflight validation failed.');

        return ['valid' => false, 'errors' => [$msg], 'warnings' => []];
    }

    public function createCampaignPaused(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): array
    {
        try {
            $res = Http::timeout(15)->asForm()->post(
                $this->url("/{$account->external_account_id}/campaigns"),
                $this->campaignPayload($connection, $campaign),
            );
        } catch (ConnectionException $e) {
            throw new AmbiguousProviderOutcomeException('Meta campaign creation timed out; outcome unknown.', 0, $e);
        }

        if (! $res->successful()) {
            $msg = (string) ($res->json('error.error_user_msg') ?? $res->json('error.message') ?? 'Meta campaign creation failed.');
            throw new ApiException('advertising.provider_error', $msg, 502);
        }

        $extId = (string) ($res->json('id') ?? '');
        if ($extId === '') {
            throw new AmbiguousProviderOutcomeException('Meta returned no campaign id; reconcile before retrying.');
        }

        return [
            'external_campaign_id' => $extId,
            'provider_status' => 'PAUSED',
            'native_metadata' => ['api_version' => $this->apiVersion(), 'hierarchy' => 'campaign_adset_ad'],
        ];
    }

    public function setCampaignStatus(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign, string $targetStatus): array
    {
        $metaStatus = $targetStatus === 'active' ? 'ACTIVE' : 'PAUSED';
        try {
            $res = Http::timeout(15)->asForm()->post($this->url("/{$campaign->external_campaign_id}"), [
                'access_token' => (string) $connection->access_token_encrypted,
                'status' => $metaStatus,
            ]);
        } catch (ConnectionException $e) {
            throw new AmbiguousProviderOutcomeException('Meta status update timed out; outcome unknown.', 0, $e);
        }

        if (! $res->successful()) {
            $msg = (string) ($res->json('error.message') ?? 'Meta status update failed.');
            throw new ApiException('advertising.provider_error', $msg, 502);
        }

        return ['provider_status' => $metaStatus];
    }

    public function findCampaignForReconciliation(AdvertisingConnection $connection, AdvertisingAccount $account, AdvertisingCampaign $campaign): ?array
    {
        $res = Http::timeout(15)->get($this->url("/{$account->external_account_id}/campaigns"), [
            'access_token' => (string) $connection->access_token_encrypted,
            'fields' => 'id,name,status,effective_status,objective',
        ]);
        if (! $res->successful()) {
            return null;
        }

        /** @var mixed $rows */
        $rows = $res->json('data');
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
                    'native_metadata' => ['effective_status' => $row['effective_status'] ?? $ps],
                ];
            }
        }

        return null;
    }

    public function syncCampaigns(AdvertisingConnection $connection, AdvertisingAccount $account): array
    {
        $token = (string) $connection->access_token_encrypted;
        $res = Http::timeout(20)->get($this->url("/{$account->external_account_id}/campaigns"), [
            'access_token' => $token,
            'fields' => 'id,name,status,effective_status,objective,daily_budget,lifetime_budget,special_ad_categories',
        ]);
        if (! $res->successful()) {
            throw new ApiException('advertising.provider_error', 'Failed to sync Meta campaigns.', 502);
        }

        $out = [];
        /** @var mixed $rows */
        $rows = $res->json('data');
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
            $adSets = $this->fetchAdSets($token, $extId);

            $out[] = [
                'external_campaign_id' => $extId,
                'name' => (string) ($row['name'] ?? $extId),
                'campaign_type' => 'META_AUCTION',
                'objective' => (string) ($row['objective'] ?? 'OUTCOME_TRAFFIC'),
                'status' => $ps === 'ACTIVE' ? 'active' : 'paused',
                'provider_status' => $ps,
                'currency' => $account->currency,
                'daily_budget_minor' => isset($row['daily_budget']) && is_numeric($row['daily_budget']) ? (int) $row['daily_budget'] : null,
                'lifetime_budget_minor' => isset($row['lifetime_budget']) && is_numeric($row['lifetime_budget']) ? (int) $row['lifetime_budget'] : null,
                'native_metadata' => [
                    'effective_status' => $row['effective_status'] ?? $ps,
                    'special_ad_categories' => $row['special_ad_categories'] ?? [],
                ],
                'ad_sets' => $adSets,
            ];
        }

        return $out;
    }

    /** @return list<array{external_id: string, name: string, status: string, daily_budget_minor: int|null, native_metadata: array<string, mixed>}> */
    private function fetchAdSets(string $token, string $campaignId): array
    {
        $res = Http::timeout(15)->get($this->url("/{$campaignId}/adsets"), [
            'access_token' => $token,
            'fields' => 'id,name,status,daily_budget,optimization_goal',
        ]);
        if (! $res->successful()) {
            return [];
        }

        $out = [];
        /** @var mixed $rows */
        $rows = $res->json('data');
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $id = (string) ($row['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $out[] = [
                    'external_id' => $id,
                    'name' => (string) ($row['name'] ?? $id),
                    'status' => strtolower((string) ($row['status'] ?? 'paused')),
                    'daily_budget_minor' => isset($row['daily_budget']) && is_numeric($row['daily_budget']) ? (int) $row['daily_budget'] : null,
                    'native_metadata' => ['optimization_goal' => $row['optimization_goal'] ?? null],
                ];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function campaignPayload(AdvertisingConnection $connection, AdvertisingCampaign $campaign): array
    {
        $categories = $campaign->special_ad_categories ?? [];
        $payload = [
            'access_token' => (string) $connection->access_token_encrypted,
            'name' => $campaign->name,
            'objective' => $campaign->objective,
            // Non-negotiable: always create in PAUSED state.
            'status' => 'PAUSED',
            'special_ad_categories' => json_encode($categories),
        ];
        if ($campaign->daily_budget_minor !== null) {
            $payload['daily_budget'] = $campaign->daily_budget_minor;
        }
        if ($campaign->lifetime_budget_minor !== null) {
            $payload['lifetime_budget'] = $campaign->lifetime_budget_minor;
        }

        return $payload;
    }

    private function url(string $path): string
    {
        return "https://graph.facebook.com/{$this->apiVersion()}{$path}";
    }
}
