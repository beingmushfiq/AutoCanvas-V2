<?php

declare(strict_types=1);

use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingCampaign;
use App\Modules\Advertising\Domain\AdvertisingConnection;
use App\Modules\Billing\Domain\Subscription;
use App\Modules\PlatformAdmin\Application\PlatformControls;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'features.advertising' => true,
        'advertising.providers.meta.app_id' => 'meta_test_app_id',
        'advertising.providers.meta.app_secret' => 'meta_test_secret',
        'advertising.providers.meta.redirect_uri' => 'https://app.test/api/v1/advertising/oauth/meta/callback',
        'advertising.providers.meta.access_approved' => true,
        'advertising.providers.google.client_id' => 'google_test_client_id',
        'advertising.providers.google.client_secret' => 'google_test_secret',
        'advertising.providers.google.cloud_project_id' => 'autocanvas-gcp-test',
        'advertising.providers.google.redirect_uri' => 'https://app.test/api/v1/advertising/oauth/google/callback',
        'advertising.providers.google.access_approved' => true,
    ]);
    PlatformControls::flushCache();
});

function givePaidPlan($workspace, string $plan = 'pro'): void
{
    Subscription::query()->create([
        'workspace_id' => $workspace->id,
        'gateway' => 'simulated',
        'plan_key' => $plan,
        'interval' => 'month',
        'status' => 'active',
        'current_period_start' => now()->subDay(),
        'current_period_end' => now()->addMonth(),
        'auto_renew' => false,
    ]);
}

it('completes single-use OAuth + PKCE flow for Meta v27.0 and blocks state replay', function (): void {
    [$owner, $ws] = orgOwner();
    givePaidPlan($ws);

    Http::fake([
        'https://graph.facebook.com/v27.0/oauth/access_token*' => Http::response([
            'access_token' => 'meta_tok_123',
            'expires_in' => 5184000,
        ]),
        'https://graph.facebook.com/v27.0/me/adaccounts*' => Http::response([
            'data' => [[
                'id' => 'act_998877',
                'account_id' => '998877',
                'name' => 'Acme Meta Account',
                'currency' => 'USD',
                'timezone_name' => 'Asia/Dhaka',
                'account_status' => 1,
            ]],
        ]),
    ]);

    $init = $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/accounts/connect", ['provider' => 'meta'])
        ->assertOk();

    $url = (string) $init->json('data.url');
    expect($url)->toContain('https://www.facebook.com/v27.0/dialog/oauth')
        ->and($url)->toContain('code_challenge=')
        ->and($url)->toContain('code_challenge_method=S256');

    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $state = (string) ($q['state'] ?? '');

    $this->get("/api/v1/advertising/oauth/meta/callback?state={$state}&code=auth_code_1")
        ->assertRedirect();

    $account = AdvertisingAccount::query()->where('workspace_id', $ws->id)->where('external_account_id', 'act_998877')->firstOrFail();
    expect($account->provider)->toBe('meta')
        ->and($account->capabilities()->count())->toBeGreaterThanOrEqual(4);

    // State replay MUST fail with 400.
    $this->get("/api/v1/advertising/oauth/meta/callback?state={$state}&code=auth_code_1")
        ->assertStatus(400)
        ->assertJsonPath('error.code', 'advertising.invalid_oauth_state');
});

it('syncs Meta campaigns with native Ad Sets, creates drafts PAUSED idempotently, validates, publishes, and reconciles unknown_outcome timeouts', function (): void {
    [$owner, $ws] = orgOwner();
    givePaidPlan($ws);

    $conn = AdvertisingConnection::query()->create([
        'workspace_id' => $ws->id,
        'provider' => 'meta',
        'access_token_encrypted' => 'meta_tok_abc',
        'status' => 'active',
        'connected_by' => $owner->id,
    ]);
    $acct = AdvertisingAccount::query()->create([
        'workspace_id' => $ws->id,
        'connection_id' => $conn->id,
        'provider' => 'meta',
        'external_account_id' => 'act_100',
        'name' => 'Meta Main',
        'currency' => 'USD',
        'timezone' => 'UTC',
        'status' => 'active',
        'health' => 'healthy',
    ]);

    $step = 0;
    Http::fake([
        'https://graph.facebook.com/v27.0/act_100/campaigns*' => function () use (&$step) {
            $step++;
            if ($step === 1) {
                return Http::response(['data' => [['id' => 'cmp_1', 'name' => 'Existing Meta Campaign', 'status' => 'ACTIVE', 'effective_status' => 'ACTIVE', 'objective' => 'OUTCOME_SALES', 'daily_budget' => '5000']]]);
            }
            if ($step === 2) {
                return Http::response(['success' => true]);
            }
            if ($step === 3) {
                throw new ConnectionException('cURL timeout');
            }

            return Http::response(['data' => [['id' => 'cmp_reconciled', 'name' => 'Launch Sale', 'status' => 'PAUSED', 'effective_status' => 'PAUSED']]]);
        },
        'https://graph.facebook.com/v27.0/cmp_1/adsets*' => Http::response([
            'data' => [['id' => 'as_1', 'name' => 'Lookalike Set', 'status' => 'ACTIVE', 'daily_budget' => '2500', 'optimization_goal' => 'OFFSITE_CONVERSIONS']],
        ]),
    ]);

    // Sync pulls campaign + native ad_set
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/accounts/{$acct->id}/sync")
        ->assertOk()
        ->assertJsonPath('data.campaigns_synced', 1);

    $synced = AdvertisingCampaign::query()->where('external_campaign_id', 'cmp_1')->firstOrFail();
    $this->actingAs($owner)
        ->getJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns/{$synced->id}")
        ->assertOk()
        ->assertJsonPath('data.ad_sets.0.external_id', 'as_1');

    // Create draft idempotently (always PAUSED)
    $payload = [
        'account_id' => $acct->id,
        'name' => 'Launch Sale',
        'campaign_type' => 'META_AUCTION',
        'objective' => 'OUTCOME_SALES',
        'daily_budget_minor' => 4000,
        'special_ad_categories' => ['NONE'],
    ];
    $c1 = $this->actingAs($owner)
        ->withHeader('Idempotency-Key', 'idem-launch-1')
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns", $payload)
        ->assertCreated()
        ->assertJsonPath('data.status', 'paused');

    $c2 = $this->actingAs($owner)
        ->withHeader('Idempotency-Key', 'idem-launch-1')
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns", $payload)
        ->assertCreated();
    expect($c1->json('data.id'))->toBe($c2->json('data.id'));

    $id = (string) $c1->json('data.id');

    // Preflight validate
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns/{$id}/validate")
        ->assertOk()
        ->assertJsonPath('data.valid', true);

    // Publish without confirm_launch=true is rejected
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns/{$id}/publish", ['confirm_launch' => false])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'advertising.launch_confirmation_required');

    // Publish with timeout transitions safely to unknown_outcome (never auto-retries)
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns/{$id}/publish", ['confirm_launch' => true])
        ->assertOk()
        ->assertJsonPath('data.status', 'unknown_outcome');

    // Re-publish blocked until reconciled
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns/{$id}/publish", ['confirm_launch' => true])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'advertising.reconciliation_required');

    // Reconcile resolves safely when found on provider
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns/{$id}/reconcile")
        ->assertOk()
        ->assertJsonPath('data.external_campaign_id', 'cmp_reconciled')
        ->assertJsonPath('data.status', 'paused');
});

it('syncs Google Ads v26 using Cloud Project header (no legacy developer-token) preserving Ad Groups vs Performance Max Asset Groups', function (): void {
    [$owner, $ws] = orgOwner();
    givePaidPlan($ws);

    $conn = AdvertisingConnection::query()->create([
        'workspace_id' => $ws->id,
        'provider' => 'google',
        'access_token_encrypted' => 'google_tok_xyz',
        'status' => 'active',
        'connected_by' => $owner->id,
    ]);
    $acct = AdvertisingAccount::query()->create([
        'workspace_id' => $ws->id,
        'connection_id' => $conn->id,
        'provider' => 'google',
        'external_account_id' => '1234567890',
        'name' => 'Google Ads Main',
        'currency' => 'USD',
        'timezone' => 'UTC',
        'status' => 'active',
        'health' => 'healthy',
    ]);

    Http::fake([
        'https://googleads.googleapis.com/v26/customers/1234567890/googleAds:search' => function ($request) {
            expect($request->hasHeader('developer-token'))->toBeFalse()
                ->and($request->header('x-goog-user-project'))->toBe(['autocanvas-gcp-test']);

            $q = (string) ($request['query'] ?? '');
            if (str_contains($q, 'FROM campaign')) {
                return Http::response(['results' => [
                    ['campaign' => ['id' => 'g_search_1', 'name' => 'Brand Search', 'status' => 'ENABLED', 'advertisingChannelType' => 'SEARCH']],
                    ['campaign' => ['id' => 'g_pmax_1', 'name' => 'PMax Retail', 'status' => 'PAUSED', 'advertisingChannelType' => 'PERFORMANCE_MAX']],
                ]]);
            }
            if (str_contains($q, 'FROM ad_group')) {
                return Http::response(['results' => [
                    ['adGroup' => ['id' => 'ag_1', 'name' => 'Core Keywords', 'status' => 'ENABLED']],
                ]]);
            }
            if (str_contains($q, 'FROM asset_group')) {
                return Http::response(['results' => [
                    ['assetGroup' => ['id' => 'asg_1', 'name' => 'Winter Collection Assets', 'status' => 'PAUSED']],
                ]]);
            }

            return Http::response(['results' => []]);
        },
    ]);

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/accounts/{$acct->id}/sync")
        ->assertOk()
        ->assertJsonPath('data.campaigns_synced', 2);

    $search = AdvertisingCampaign::query()->where('external_campaign_id', 'g_search_1')->firstOrFail();
    $pmax = AdvertisingCampaign::query()->where('external_campaign_id', 'g_pmax_1')->firstOrFail();

    $this->actingAs($owner)
        ->getJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns/{$search->id}")
        ->assertOk()
        ->assertJsonPath('data.ad_groups.0.external_id', 'ag_1')
        ->assertJsonCount(0, 'data.asset_groups');

    $this->actingAs($owner)
        ->getJson("/api/v1/workspaces/{$ws->id}/advertising/campaigns/{$pmax->id}")
        ->assertOk()
        ->assertJsonPath('data.asset_groups.0.external_id', 'asg_1')
        ->assertJsonCount(0, 'data.ad_groups');
});
