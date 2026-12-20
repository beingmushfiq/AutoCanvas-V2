<?php

declare(strict_types=1);

use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingConnection;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentStatus;
use App\Modules\PlatformAdmin\Application\PlatformControls;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config([
        'features.advertising' => true,
        'advertising.providers.meta.app_id' => 'meta_id',
        'advertising.providers.meta.app_secret' => 'meta_secret',
        'advertising.providers.meta.redirect_uri' => 'https://app.test/cb/meta',
        'advertising.providers.meta.access_approved' => true,
        'advertising.providers.linkedin.client_id' => 'li_id',
        'advertising.providers.linkedin.client_secret' => 'li_secret',
        'advertising.providers.linkedin.redirect_uri' => 'https://app.test/cb/li',
        'advertising.providers.linkedin.access_approved' => true,
    ]);
    PlatformControls::flushCache();
});

it('creates unified briefs with compatibility warnings and reports partial status when only some providers launch', function (): void {
    [$owner, $ws] = orgOwner();

    $metaConn = AdvertisingConnection::query()->create(['workspace_id' => $ws->id, 'provider' => 'meta', 'access_token_encrypted' => 'm_tok', 'status' => 'active']);
    $liConn = AdvertisingConnection::query()->create(['workspace_id' => $ws->id, 'provider' => 'linkedin', 'access_token_encrypted' => 'l_tok', 'status' => 'active']);

    $meta = AdvertisingAccount::query()->create(['workspace_id' => $ws->id, 'connection_id' => $metaConn->id, 'provider' => 'meta', 'external_account_id' => 'act_1', 'name' => 'Meta USD', 'currency' => 'USD', 'timezone' => 'UTC', 'status' => 'active', 'health' => 'healthy']);
    $linkedin = AdvertisingAccount::query()->create(['workspace_id' => $ws->id, 'connection_id' => $liConn->id, 'provider' => 'linkedin', 'external_account_id' => 'li_1', 'name' => 'LinkedIn BDT', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'status' => 'active', 'health' => 'healthy']);

    $res = $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/briefs", [
            'name' => 'Q4 Launch',
            'objective' => 'LEAD_GENERATION',
            'targets' => [
                ['account_id' => $meta->id, 'campaign_type' => 'META_AUCTION', 'objective' => 'OUTCOME_LEADS', 'daily_budget_minor' => 5000],
                ['account_id' => $linkedin->id, 'campaign_type' => 'SPONSORED_UPDATES', 'objective' => 'LEAD_GENERATION', 'daily_budget_minor' => 100000],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.overall_status', 'draft')
        ->assertJsonCount(2, 'data.campaigns');

    $warnings = implode(' | ', $res->json('data.compatibility_warnings'));
    expect($warnings)->toContain('multiple currencies')
        ->and($warnings)->toContain('LinkedIn')
        ->and($res->json('data.campaigns.0.status'))->toBe('paused')
        ->and($res->json('data.campaigns.1.status'))->toBe('paused');

    $briefId = (string) $res->json('data.id');

    // Requires explicit confirm_launch=true
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/briefs/{$briefId}/launch", ['confirm_launch' => false])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'advertising.launch_confirmation_required');

    // Meta succeeds, LinkedIn returns 500 -> MUST report `partial`, never `published`!
    Http::fake([
        'https://graph.facebook.com/v27.0/act_1/campaigns' => Http::response(['id' => 'meta_cmp_9']),
        'https://graph.facebook.com/v27.0/meta_cmp_9' => Http::response(['success' => true]),
        'https://api.linkedin.com/rest/adAccounts/li_1/adCampaigns' => Http::response(['message' => 'Policy rejection'], 400),
    ]);

    $launch = $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/briefs/{$briefId}/launch", ['confirm_launch' => true])
        ->assertOk()
        ->assertJsonPath('data.overall_status', 'partial')
        ->assertJsonPath('data.succeeded', 1)
        ->assertJsonPath('data.failed', 1);

    expect($launch->json('data.overall_status'))->not->toBe('published');
});

it('separates dark ads from promoted organic posts, enforces eligibility and copy limits, and labels previews as estimated', function (): void {
    [$owner, $ws] = orgOwner();
    $brand = Brand::query()->create(['workspace_id' => $ws->id, 'name' => 'Acme', 'slug' => 'acme', 'status' => 'active']);

    // Dark ad exceeding Meta 40-char headline limit and using non-preferred ratio
    $dark = $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/creatives", [
            'provider' => 'meta',
            'format' => 'image',
            'headline' => 'This headline is way longer than the forty character Meta limit!',
            'destination_url' => 'https://example.com/offer',
            'aspect_ratio' => '3:2',
        ])
        ->assertCreated()
        ->assertJsonPath('data.origin', 'independent_dark_ad')
        ->assertJsonPath('data.validation_status', 'invalid');

    expect($dark->json('data.validation_errors.0'))->toContain('40 characters')
        ->and($dark->json('data.validation_warnings.0'))->toContain('never silently crops');

    // Estimated previews are always clearly labelled
    $this->actingAs($owner)
        ->getJson("/api/v1/workspaces/{$ws->id}/advertising/creatives/{$dark->json('data.id')}/previews")
        ->assertOk()
        ->assertJsonPath('data.0.is_estimated', true)
        ->assertJsonPath('data.0.disclaimer', 'Estimated layout preview — not an official provider render.');

    // Draft organic post CANNOT be promoted
    $draft = ContentItem::query()->create([
        'workspace_id' => $ws->id,
        'brand_id' => $brand->id,
        'title' => 'Unpublished Draft',
        'status' => ContentStatus::DRAFT,
    ]);
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/creatives/from-post", [
            'content_id' => $draft->id,
            'provider' => 'meta',
            'headline' => 'Short headline',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'advertising.post_not_eligible');

    // Published organic post CAN be promoted with explicit origin
    $published = ContentItem::query()->create([
        'workspace_id' => $ws->id,
        'brand_id' => $brand->id,
        'title' => 'Live Launch Post',
        'status' => ContentStatus::PUBLISHED,
    ]);
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/creatives/from-post", [
            'content_id' => $published->id,
            'provider' => 'tiktok',
            'headline' => 'Live launch Spark Ad',
            'destination_url' => 'https://example.com',
        ])
        ->assertCreated()
        ->assertJsonPath('data.origin', 'promoted_organic_post')
        ->assertJsonPath('data.source_content_id', $published->id)
        ->assertJsonPath('data.format', 'spark_ad')
        ->assertJsonPath('data.validation_status', 'valid');
});
