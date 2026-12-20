<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Application;

use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingCampaign;
use App\Modules\Advertising\Domain\AdvertisingCampaignBrief;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;

/**
 * Orchestrates Unified Campaign Briefs across multiple native advertising providers.
 * Never reports a brief as `published` unless EVERY selected provider campaign succeeds.
 */
final class UnifiedBriefService
{
    public function __construct(
        private readonly CampaignManagementService $campaigns,
    ) {}

    /** @param array<string, mixed> $input */
    public function create(Workspace $workspace, User $actor, array $input): AdvertisingCampaignBrief
    {
        $brandId = isset($input['brand_id']) && is_string($input['brand_id']) ? $input['brand_id'] : null;
        if ($brandId !== null && ! Brand::query()->where('workspace_id', $workspace->id)->where('id', $brandId)->exists()) {
            throw new ApiException('not_found', 'Brand not found in this workspace.', 404);
        }

        /** @var list<array<string, mixed>> $targets */
        $targets = is_array($input['targets'] ?? null) ? array_values($input['targets']) : [];
        if ($targets === []) {
            throw new ApiException('validation_failed', 'At least one advertiser account target is required.', 422);
        }

        $accounts = [];
        $currencies = [];
        $warnings = [];

        foreach ($targets as $target) {
            $account = AdvertisingAccount::query()
                ->where('workspace_id', $workspace->id)
                ->where('id', (string) ($target['account_id'] ?? ''))
                ->first();
            if ($account === null) {
                throw new ApiException('not_found', 'One or more advertiser accounts were not found in this workspace.', 404);
            }
            $accounts[$account->id] = $account;
            $currencies[$account->currency] = true;

            $campaignType = strtoupper((string) ($target['campaign_type'] ?? ''));
            if ($account->provider === 'tiktok') {
                $warnings[] = 'TikTok non-Search Sales, App Promotion, and Lead Generation route strictly to Upgraded Smart+ APIs ahead of Jan 1, 2027.';
            }
            if ($account->provider === 'linkedin') {
                $warnings[] = 'LinkedIn uses Sponsored Account → Campaign Group → Campaign hierarchy and does not offer a Billing API.';
            }
            if ($account->provider === 'google' && $campaignType === 'PERFORMANCE_MAX') {
                $warnings[] = 'Google Performance Max uses Asset Groups rather than conventional Ad Groups.';
            }
        }

        if (count($currencies) > 1) {
            $list = implode(', ', array_keys($currencies));
            $warnings[] = "Selected accounts use multiple currencies ({$list}). Budgets are preserved in each account's native currency and never silently combined.";
        }

        $brief = AdvertisingCampaignBrief::query()->create([
            'workspace_id' => $workspace->id,
            'brand_id' => $brandId,
            'name' => (string) $input['name'],
            'objective' => strtoupper((string) $input['objective']),
            'description' => isset($input['description']) ? (string) $input['description'] : null,
            'target_audience' => isset($input['target_audience']) ? (string) $input['target_audience'] : null,
            'geo_market' => isset($input['geo_market']) ? (string) $input['geo_market'] : null,
            'offer' => isset($input['offer']) ? (string) $input['offer'] : null,
            'landing_page_url' => isset($input['landing_page_url']) ? (string) $input['landing_page_url'] : null,
            'primary_cta' => isset($input['primary_cta']) ? (string) $input['primary_cta'] : null,
            'conversion_goal' => isset($input['conversion_goal']) ? (string) $input['conversion_goal'] : null,
            'overall_status' => 'draft',
            'compatibility_warnings' => array_values(array_unique($warnings)),
            'created_by' => $actor->id,
        ]);

        foreach ($targets as $target) {
            $account = $accounts[(string) $target['account_id']];
            $campaign = $this->campaigns->createDraft($workspace, $actor, [
                'account_id' => $account->id,
                'brand_id' => $brandId,
                'name' => "{$brief->name} ({$account->provider})",
                'campaign_type' => (string) $target['campaign_type'],
                'objective' => (string) $target['objective'],
                'daily_budget_minor' => $target['daily_budget_minor'] ?? null,
                'special_ad_categories' => $target['special_ad_categories'] ?? [],
                'native_metadata' => ['brief_id' => $brief->id],
            ]);
            $campaign->brief_id = $brief->id;
            $campaign->save();
        }

        AdvertisingAudit::record($workspace, $actor, 'advertising.brief_created', 'AdvertisingCampaignBrief', $brief->id, [
            'targets_count' => count($targets),
        ]);

        return $brief->load('campaigns');
    }

    /**
     * Launch eligible provider campaigns independently.
     *
     * @return array{brief_id: string, overall_status: string, succeeded: int, failed: int, results: list<array{campaign_id: string, provider: string, status: string, error: string|null}>}
     */
    public function launch(Workspace $workspace, User $actor, AdvertisingCampaignBrief $brief, bool $confirmLaunch): array
    {
        if (! $confirmLaunch) {
            throw new ApiException('advertising.launch_confirmation_required', 'Explicit confirm_launch=true is required to launch a multi-platform brief.', 422);
        }

        $brief->load('campaigns.account.connection');
        $succeeded = 0;
        $failed = 0;
        $results = [];

        /** @var AdvertisingCampaign $campaign */
        foreach ($brief->campaigns as $campaign) {
            try {
                $updated = $this->campaigns->publish($workspace, $actor, $campaign, true);
                if ($updated->status === 'active') {
                    $succeeded++;
                    $results[] = ['campaign_id' => $updated->id, 'provider' => $updated->provider, 'status' => 'active', 'error' => null];
                } else {
                    $failed++;
                    $results[] = ['campaign_id' => $updated->id, 'provider' => $updated->provider, 'status' => $updated->status, 'error' => $updated->last_error];
                }
            } catch (ApiException $e) {
                $failed++;
                $results[] = ['campaign_id' => $campaign->id, 'provider' => $campaign->provider, 'status' => 'failed', 'error' => $e->getMessage()];
            }
        }

        $overallStatus = match (true) {
            $succeeded > 0 && $failed === 0 => 'published',
            $succeeded > 0 => 'partial',
            default => 'failed',
        };

        $brief->overall_status = $overallStatus;
        $brief->save();

        AdvertisingAudit::record($workspace, $actor, 'advertising.brief_launched', 'AdvertisingCampaignBrief', $brief->id, [
            'overall_status' => $overallStatus,
            'succeeded' => $succeeded,
            'failed' => $failed,
        ]);

        return [
            'brief_id' => $brief->id,
            'overall_status' => $overallStatus,
            'succeeded' => $succeeded,
            'failed' => $failed,
            'results' => $results,
        ];
    }
}
