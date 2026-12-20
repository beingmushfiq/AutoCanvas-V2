<?php

declare(strict_types=1);

use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingCampaign;
use App\Modules\Advertising\Domain\AdvertisingConnection;
use App\Modules\PlatformAdmin\Application\PlatformControls;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'features.advertising' => true,
        'advertising.providers.tiktok.app_id' => 'tt_app_1',
        'advertising.providers.tiktok.app_secret' => 'tt_secret_1',
        'advertising.providers.tiktok.redirect_uri' => 'https://app.test/api/v1/advertising/oauth/tiktok/callback',
        'advertising.providers.tiktok.access_approved' => true,
        'advertising.providers.linkedin.client_id' => 'li_client_1',
        'advertising.providers.linkedin.client_secret' => 'li_secret_1',
        'advertising.providers.linkedin.redirect_uri' => 'https://app.test/api/v1/advertising/oauth/linkedin/callback',
        'advertising.providers.linkedin.access_approved' => true,
        'advertising.providers.linkedin.lead_sync_approved' => false,
    ]);
    PlatformControls::flushCache();
});

it('routes TikTok non-Search Sales/App/Lead Generation strictly to Upgraded Smart+ endpoints in DISABLE/PAUSED state', function (): void {
    [$owner, $ws] = orgOwner();

    $conn = AdvertisingConnection::query()->create([
        'workspace_id' => $ws->id,
        'provider' => 'tiktok',
        'access_token_encrypted' => 'tt_tok_123',
        'status' => 'active',
        'connected_by' => $owner->id,
    ]);
    $acct = AdvertisingAccount::query()->create([
        'workspace_id' => $ws->id,
        'connection_id' => $conn->id,
        'provider' => 'tiktok',
        'external_account_id' => '700012345',
        'name' => 'TikTok Retail',
        'currency' => 'USD',
        'timezone' => 'UTC',
        'status' => 'active',
        'health' => 'healthy',
    ]);

    $calledSmartPlus = false;
    $calledLegacy = false;

    Http::fake([
        'https://business-api.tiktok.com/open_api/v1.3/smart_plus/campaign/create/' => function ($req) use (&$calledSmartPlus) {
            $calledSmartPlus = true;
            expect($req['operation_status'])->toBe('DISABLE');

            return Http::response(['code' => 0, 'message' => 'OK', 'data' => ['campaign_id' => 'tt_sp_99']]);
        },
        'https://business-api.tiktok.com/open_api/v1.3/smart_plus/campaign/status/update/' => Http::response([
            'code' => 0, 'message' => 'OK', 'data' => [],
        ]),
        'https://business-api.tiktok.com/open_api/v1.3/campaign/create/' => function () use (&$calledLegacy) {
            $calledLegacy = true;

            return Http::response(['code' => 0, 'data' => ['campaign_id' => 'legacy_bad']]);
        },
    ]);

    $draft = $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns", [
            'account_id' => $acct->id,
            'name' => 'TikTok Lead Gen',
            'campaign_type' => 'SMART_PLUS',
            'objective' => 'LEAD_GENERATION',
            'daily_budget_minor' => 5000,
        ])
        ->assertCreated()
        ->assertJsonPath('data.status', 'paused');

    $id = (string) $draft->json('data.id');

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns/{$id}/publish", ['confirm_launch' => true])
        ->assertOk()
        ->assertJsonPath('data.external_campaign_id', 'tt_sp_99')
        ->assertJsonPath('data.status', 'active');

    expect($calledSmartPlus)->toBeTrue()->and($calledLegacy)->toBeFalse();
});

it('syncs LinkedIn 202611 with native Campaign Groups, marks Billing API UNAVAILABLE, and gates Lead Sync as REQUIRES_APPROVAL', function (): void {
    [$owner, $ws] = orgOwner();

    $conn = AdvertisingConnection::query()->create([
        'workspace_id' => $ws->id,
        'provider' => 'linkedin',
        'access_token_encrypted' => 'li_tok_456',
        'status' => 'active',
        'connected_by' => $owner->id,
    ]);
    $acct = AdvertisingAccount::query()->create([
        'workspace_id' => $ws->id,
        'connection_id' => $conn->id,
        'provider' => 'linkedin',
        'external_account_id' => '501234',
        'name' => 'Acme B2B LinkedIn',
        'currency' => 'USD',
        'timezone' => 'UTC',
        'status' => 'active',
        'health' => 'healthy',
    ]);

    Http::fake([
        'https://api.linkedin.com/rest/adAccounts/501234/adCampaignGroups*' => function ($req) {
            expect($req->header('LinkedIn-Version'))->toBe(['202611'])
                ->and($req->header('X-Restli-Protocol-Version'))->toBe(['2.0.0']);

            return Http::response(['elements' => [[
                'id' => 'grp_10',
                'name' => 'Q4 Enterprise ABM',
                'status' => 'ACTIVE',
                'totalBudget' => ['amount' => '1200.00', 'currencyCode' => 'USD'],
            ]]]);
        },
        'https://api.linkedin.com/rest/adAccounts/501234/adCampaigns*' => function ($req) {
            expect($req->header('LinkedIn-Version'))->toBe(['202611'])
                ->and($req->header('X-Restli-Protocol-Version'))->toBe(['2.0.0']);

            return Http::response(['elements' => [[
                'id' => 'li_cmp_1',
                'name' => 'CTO Sponsored Content',
                'status' => 'PAUSED',
                'type' => 'SPONSORED_UPDATES',
                'objectiveType' => 'LEAD_GENERATION',
                'campaignGroup' => 'urn:li:sponsoredCampaignGroup:grp_10',
                'dailyBudget' => ['amount' => '75.00', 'currencyCode' => 'USD'],
            ]]]);
        },
    ]);

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/accounts/{$acct->id}/sync")
        ->assertOk()
        ->assertJsonPath('data.campaigns_synced', 1);

    $cmp = AdvertisingCampaign::query()->where('external_campaign_id', 'li_cmp_1')->firstOrFail();

    $this->actingAs($owner)
        ->getJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns/{$cmp->id}")
        ->assertOk()
        ->assertJsonPath('data.campaign_groups.0.external_id', 'grp_10')
        ->assertJsonPath('data.campaign_groups.0.name', 'Q4 Enterprise ABM');

    $caps = collect(
        $this->actingAs($owner)
            ->getJson("/api/v1/workspaces/{$ws->id}/advertising/accounts/{$acct->id}/capabilities")
            ->assertOk()
            ->json('data'),
    )->keyBy('resource_type');

    expect($caps['lead_form_responses']['state'])->toBe('REQUIRES_APPROVAL')
        ->and($caps['billing_method']['state'])->toBe('UNAVAILABLE');
});
