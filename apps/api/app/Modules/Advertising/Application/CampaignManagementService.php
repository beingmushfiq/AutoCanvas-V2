<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Application;

use App\Modules\Advertising\Contracts\AdvertisingProviderAdapter;
use App\Modules\Advertising\Contracts\AmbiguousProviderOutcomeException;
use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingAccountCapability;
use App\Modules\Advertising\Domain\AdvertisingAdGroup;
use App\Modules\Advertising\Domain\AdvertisingAdSet;
use App\Modules\Advertising\Domain\AdvertisingAssetGroup;
use App\Modules\Advertising\Domain\AdvertisingCampaign;
use App\Modules\Advertising\Domain\AdvertisingCampaignGroup;
use App\Modules\Advertising\Domain\AdvertisingConnection;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;

/**
 * Orchestrates campaign creation (PAUSED by default), preflight validation,
 * guarded publication, pause/resume, sync, and unknown_outcome reconciliation.
 */
final class CampaignManagementService
{
    public function __construct(
        private readonly AdvertisingProviderRegistry $providers,
        private readonly AdvertisingCapabilityGuard $guard,
        private readonly FinancialGuardrailsService $guardrails,
    ) {}

    /** @return array{account_id: string, campaigns_synced: int, capabilities_synced: int, synced_at: string} */
    public function syncAccount(Workspace $workspace, User $actor, AdvertisingAccount $account): array
    {
        $this->guard->ensureKillSwitchAllows('sync');
        $connection = $this->requireConnection($account);
        $adapter = $this->requireAdapter($account->provider);

        $capabilities = $adapter->discoverCapabilities($account);
        foreach ($capabilities as $cap) {
            AdvertisingAccountCapability::query()->updateOrCreate(
                [
                    'account_id' => $account->id,
                    'api_product' => $cap['api_product'],
                    'resource_type' => $cap['resource_type'],
                    'operation' => $cap['operation'],
                ],
                [
                    'workspace_id' => $workspace->id,
                    'provider' => $account->provider,
                    'state' => $cap['state']->value,
                    'required_permission' => $cap['required_permission'],
                    'api_version' => $adapter->apiVersion(),
                    'restriction_reason' => $cap['restriction_reason'],
                    'verified_at' => now(),
                ],
            );
        }

        $remoteCampaigns = $adapter->syncCampaigns($connection, $account);
        $synced = 0;

        foreach ($remoteCampaigns as $rc) {
            $campaignGroupId = null;
            if (isset($rc['campaign_group'])) {
                $cg = $rc['campaign_group'];
                $group = AdvertisingCampaignGroup::query()->updateOrCreate(
                    ['account_id' => $account->id, 'external_group_id' => $cg['external_id']],
                    [
                        'workspace_id' => $workspace->id,
                        'name' => $cg['name'],
                        'status' => $cg['status'],
                        'total_budget_minor' => $cg['total_budget_minor'],
                        'currency' => $account->currency,
                        'native_metadata' => $cg['native_metadata'],
                    ],
                );
                $campaignGroupId = $group->id;
            }

            $campaign = AdvertisingCampaign::query()->updateOrCreate(
                [
                    'account_id' => $account->id,
                    'external_campaign_id' => $rc['external_campaign_id'],
                ],
                [
                    'workspace_id' => $workspace->id,
                    'campaign_group_id' => $campaignGroupId,
                    'brand_id' => $account->brand_id,
                    'provider' => $account->provider,
                    'name' => $rc['name'],
                    'campaign_type' => $rc['campaign_type'],
                    'objective' => $rc['objective'],
                    'status' => $rc['status'],
                    'provider_status' => $rc['provider_status'],
                    'currency' => $rc['currency'],
                    'daily_budget_minor' => $rc['daily_budget_minor'],
                    'lifetime_budget_minor' => $rc['lifetime_budget_minor'],
                    'native_metadata' => $rc['native_metadata'],
                    'last_synced_at' => now(),
                ],
            );

            foreach ($rc['ad_sets'] ?? [] as $as) {
                AdvertisingAdSet::query()->updateOrCreate(
                    ['campaign_id' => $campaign->id, 'external_ad_set_id' => $as['external_id']],
                    [
                        'workspace_id' => $workspace->id,
                        'name' => $as['name'],
                        'status' => $as['status'],
                        'daily_budget_minor' => $as['daily_budget_minor'],
                        'native_metadata' => $as['native_metadata'],
                    ],
                );
            }

            foreach ($rc['ad_groups'] ?? [] as $ag) {
                AdvertisingAdGroup::query()->updateOrCreate(
                    ['campaign_id' => $campaign->id, 'external_ad_group_id' => $ag['external_id']],
                    [
                        'workspace_id' => $workspace->id,
                        'name' => $ag['name'],
                        'status' => $ag['status'],
                        'daily_budget_minor' => $ag['daily_budget_minor'],
                        'native_metadata' => $ag['native_metadata'],
                    ],
                );
            }

            foreach ($rc['asset_groups'] ?? [] as $ag) {
                AdvertisingAssetGroup::query()->updateOrCreate(
                    ['campaign_id' => $campaign->id, 'external_asset_group_id' => $ag['external_id']],
                    [
                        'workspace_id' => $workspace->id,
                        'name' => $ag['name'],
                        'status' => $ag['status'],
                        'native_metadata' => $ag['native_metadata'],
                    ],
                );
            }

            $synced++;
        }

        $account->last_synced_at = now();
        $account->save();

        AdvertisingAudit::record($workspace, $actor, 'advertising.account_synced', 'AdvertisingAccount', $account->id, [
            'campaigns_synced' => $synced,
            'capabilities_synced' => count($capabilities),
        ]);

        return [
            'account_id' => $account->id,
            'campaigns_synced' => $synced,
            'capabilities_synced' => count($capabilities),
            'synced_at' => $account->last_synced_at->toIso8601String(),
        ];
    }

    /** @param array<string, mixed> $input */
    public function createDraft(Workspace $workspace, User $actor, array $input, ?string $idempotencyKey = null): AdvertisingCampaign
    {
        $this->guard->ensureKillSwitchAllows('campaign.create');

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = AdvertisingCampaign::query()
                ->where('workspace_id', $workspace->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $account = AdvertisingAccount::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', (string) $input['account_id'])
            ->first();
        if ($account === null) {
            throw new ApiException('not_found', 'Advertiser account not found.', 404);
        }

        $brandId = isset($input['brand_id']) && is_string($input['brand_id']) ? $input['brand_id'] : $account->brand_id;
        if ($brandId !== null && ! Brand::query()->where('workspace_id', $workspace->id)->where('id', $brandId)->exists()) {
            throw new ApiException('not_found', 'Brand not found in this workspace.', 404);
        }

        $daily = isset($input['daily_budget_minor']) ? (int) $input['daily_budget_minor'] : null;
        $lifetime = isset($input['lifetime_budget_minor']) ? (int) $input['lifetime_budget_minor'] : null;
        $scopes = array_filter(['account' => $account->id, 'brand' => $brandId, 'workspace' => $workspace->id]);

        if ($daily !== null) {
            $this->guardrails->assertBudgetChangeAllowed($workspace, $scopes, $account->currency, 0, $daily, 'daily', false);
        }
        if ($lifetime !== null) {
            $this->guardrails->assertBudgetChangeAllowed($workspace, $scopes, $account->currency, 0, $lifetime, 'lifetime', false);
        }

        /** @var list<string> $categories */
        $categories = is_array($input['special_ad_categories'] ?? null) ? array_values(array_map('strval', $input['special_ad_categories'])) : [];

        $campaign = AdvertisingCampaign::query()->create([
            'workspace_id' => $workspace->id,
            'account_id' => $account->id,
            'brand_id' => $brandId,
            'provider' => $account->provider,
            'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
            'name' => (string) $input['name'],
            'campaign_type' => strtoupper((string) $input['campaign_type']),
            'objective' => strtoupper((string) $input['objective']),
            // Non-negotiable: always created in a non-delivering PAUSED state.
            'status' => 'paused',
            'currency' => $account->currency,
            'daily_budget_minor' => $daily,
            'lifetime_budget_minor' => $lifetime,
            'special_ad_categories' => $categories,
            'start_at' => $input['start_at'] ?? null,
            'end_at' => $input['end_at'] ?? null,
            'native_metadata' => is_array($input['native_metadata'] ?? null) ? $input['native_metadata'] : null,
            'created_by' => $actor->id,
        ]);

        AdvertisingAudit::record($workspace, $actor, 'advertising.campaign_created_paused', 'AdvertisingCampaign', $campaign->id, [
            'provider' => $campaign->provider,
            'account_id' => $account->id,
            'currency' => $campaign->currency,
            'daily_budget_minor' => $daily,
        ]);

        return $campaign;
    }

    /** @param array<string, mixed> $input */
    public function update(Workspace $workspace, User $actor, AdvertisingCampaign $campaign, array $input): AdvertisingCampaign
    {
        $this->guard->ensureKillSwitchAllows('mutate');

        $scopes = array_filter(['campaign' => $campaign->id, 'account' => $campaign->account_id, 'brand' => $campaign->brand_id, 'workspace' => $workspace->id]);

        if (array_key_exists('daily_budget_minor', $input) && $input['daily_budget_minor'] !== null) {
            $newDaily = (int) $input['daily_budget_minor'];
            $prevDaily = (int) ($campaign->daily_budget_minor ?? 0);
            if ($newDaily > $prevDaily) {
                $this->guard->ensureKillSwitchAllows('budget.increase');
            }
            $this->guardrails->assertBudgetChangeAllowed($workspace, $scopes, $campaign->currency, $prevDaily, $newDaily, 'daily', false);
            $campaign->daily_budget_minor = $newDaily;
        }

        if (array_key_exists('lifetime_budget_minor', $input) && $input['lifetime_budget_minor'] !== null) {
            $newLife = (int) $input['lifetime_budget_minor'];
            $prevLife = (int) ($campaign->lifetime_budget_minor ?? 0);
            if ($newLife > $prevLife) {
                $this->guard->ensureKillSwitchAllows('budget.increase');
            }
            $this->guardrails->assertBudgetChangeAllowed($workspace, $scopes, $campaign->currency, $prevLife, $newLife, 'lifetime', false);
            $campaign->lifetime_budget_minor = $newLife;
        }

        if (isset($input['name']) && is_string($input['name'])) {
            $campaign->name = $input['name'];
        }
        if (isset($input['special_ad_categories']) && is_array($input['special_ad_categories'])) {
            $campaign->special_ad_categories = array_values(array_map('strval', $input['special_ad_categories']));
        }
        if (isset($input['native_metadata']) && is_array($input['native_metadata'])) {
            $campaign->native_metadata = $input['native_metadata'];
        }

        $campaign->save();

        AdvertisingAudit::record($workspace, $actor, 'advertising.campaign_updated', 'AdvertisingCampaign', $campaign->id);

        return $campaign;
    }

    /** @return array{valid: bool, provider: string, errors: list<string>, warnings: list<string>} */
    public function validate(AdvertisingCampaign $campaign): array
    {
        $account = $campaign->account;
        $connection = $this->requireConnection($account);
        $adapter = $this->requireAdapter($account->provider);

        $result = $adapter->validateCampaign($connection, $account, $campaign);

        return [
            'valid' => $result['valid'],
            'provider' => $account->provider,
            'errors' => $result['errors'],
            'warnings' => $result['warnings'],
        ];
    }

    public function publish(Workspace $workspace, User $actor, AdvertisingCampaign $campaign, bool $confirmLaunch): AdvertisingCampaign
    {
        if (! $confirmLaunch) {
            throw new ApiException('advertising.launch_confirmation_required', 'Explicit confirm_launch=true is required to publish a campaign.', 422);
        }
        if ($campaign->status === 'unknown_outcome') {
            throw new ApiException('advertising.reconciliation_required', 'Campaign outcome is unknown after a network failure. Reconcile before retrying.', 409);
        }

        $this->guard->ensureKillSwitchAllows('campaign.launch');

        $account = $campaign->account;
        $connection = $this->requireConnection($account);
        $adapter = $this->requireAdapter($account->provider);

        try {
            if ($campaign->external_campaign_id === null || $campaign->external_campaign_id === '') {
                $created = $adapter->createCampaignPaused($connection, $account, $campaign);
                $campaign->external_campaign_id = $created['external_campaign_id'];
                $campaign->provider_status = $created['provider_status'];
                $campaign->native_metadata = array_merge($campaign->native_metadata ?? [], $created['native_metadata']);
                $campaign->save();
            }

            $activated = $adapter->setCampaignStatus($connection, $account, $campaign, 'active');
            $campaign->status = 'active';
            $campaign->provider_status = $activated['provider_status'];
            $campaign->last_error = null;
            $campaign->last_synced_at = now();
            $campaign->save();
        } catch (AmbiguousProviderOutcomeException $e) {
            $campaign->status = 'unknown_outcome';
            $campaign->last_error = $e->getMessage();
            $campaign->save();

            AdvertisingAudit::record($workspace, $actor, 'advertising.campaign_unknown_outcome', 'AdvertisingCampaign', $campaign->id, [
                'reason' => $e->getMessage(),
            ]);

            return $campaign;
        }

        AdvertisingAudit::record($workspace, $actor, 'advertising.campaign_published', 'AdvertisingCampaign', $campaign->id, [
            'external_campaign_id' => $campaign->external_campaign_id,
        ]);

        return $campaign;
    }

    public function pause(Workspace $workspace, User $actor, AdvertisingCampaign $campaign): AdvertisingCampaign
    {
        $this->guard->ensureKillSwitchAllows('mutate');

        if ($campaign->external_campaign_id !== null && $campaign->external_campaign_id !== '') {
            $account = $campaign->account;
            $connection = $this->requireConnection($account);
            $adapter = $this->requireAdapter($account->provider);
            $res = $adapter->setCampaignStatus($connection, $account, $campaign, 'paused');
            $campaign->provider_status = $res['provider_status'];
        }

        $campaign->status = 'paused';
        $campaign->last_synced_at = now();
        $campaign->save();

        AdvertisingAudit::record($workspace, $actor, 'advertising.campaign_paused', 'AdvertisingCampaign', $campaign->id);

        return $campaign;
    }

    public function reconcile(Workspace $workspace, User $actor, AdvertisingCampaign $campaign): AdvertisingCampaign
    {
        $account = $campaign->account;
        $connection = $this->requireConnection($account);
        $adapter = $this->requireAdapter($account->provider);

        $found = $adapter->findCampaignForReconciliation($connection, $account, $campaign);
        if ($found !== null) {
            $campaign->external_campaign_id = $found['external_campaign_id'];
            $campaign->status = $found['status'];
            $campaign->provider_status = $found['provider_status'];
            $campaign->native_metadata = array_merge($campaign->native_metadata ?? [], $found['native_metadata']);
            $campaign->last_error = null;
        } else {
            // Definitively absent on provider: safe to return to paused draft.
            $campaign->status = 'paused';
            $campaign->last_error = null;
        }
        $campaign->last_synced_at = now();
        $campaign->save();

        AdvertisingAudit::record($workspace, $actor, 'advertising.campaign_reconciled', 'AdvertisingCampaign', $campaign->id, [
            'found' => $found !== null,
            'resolved_status' => $campaign->status,
        ]);

        return $campaign;
    }

    private function requireAdapter(string $provider): AdvertisingProviderAdapter
    {
        $adapter = $this->providers->adapter($provider);
        if ($adapter === null || ! $adapter->isConfigured()) {
            throw new ApiException('advertising.not_configured', ucfirst($provider).' adapter is not configured.', 503);
        }

        return $adapter;
    }

    private function requireConnection(AdvertisingAccount $account): AdvertisingConnection
    {
        $connection = $account->connection;
        if ($connection === null || $connection->status !== 'active') {
            throw new ApiException('advertising.connection_missing', 'Active OAuth connection required for this advertiser account.', 409);
        }

        return $connection;
    }
}
