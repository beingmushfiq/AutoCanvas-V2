<?php

declare(strict_types=1);

use App\Modules\Automation\Application\Catalog;
use App\Modules\Growth\Application\ProviderCosts;
use App\Modules\LocalPresence\Domain\GbpLocation;
use App\Modules\LocalPresence\Domain\GbpReview;
use App\Modules\Website\Application\ZipWriter;
use App\Modules\Website\Domain\WebsiteCollectionEntry;
use App\Modules\Website\Domain\WebsiteProject;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['features.website' => true, 'features.gbp' => true, 'features.growth' => true]);
    [$this->owner, $this->ws] = orgOwner(name: 'Stage 16 Org');
    $this->actingAs($this->owner);
});

it('manages website templates, CMS collections with scheduled publish, privacy-aware analytics, and handover ZIP', function (): void {
    $base = "/api/v1/workspaces/{$this->ws->id}/websites";
    $siteId = $this->postJson($base, ['name' => 'Studio Site', 'site_type' => 'business'])->assertCreated()->json('data.id');
    $slug = WebsiteProject::query()->findOrFail($siteId)->slug;

    // Reusable page template (form sections forbidden at workspace level).
    $this->postJson("{$base}/templates", [
        'name' => 'Bad', 'kind' => 'page', 'sections' => [['type' => 'form', 'heading' => 'Contact']],
    ])->assertUnprocessable();

    $templateId = $this->postJson("{$base}/templates", [
        'name' => 'Hero Landing',
        'kind' => 'page',
        'description' => 'Reusable hero template',
        'sections' => [['type' => 'hero', 'heading' => 'Welcome aboard', 'subheading' => 'Built with AutoCanvas']],
    ])->assertCreated()->json('data.id');

    $pageId = $this->postJson("{$base}/{$siteId}/pages/from-template", [
        'template_id' => $templateId,
        'path' => '/',
        'title' => 'Home',
    ])->assertCreated()->json('data.id');
    $this->postJson("{$base}/{$siteId}/pages/{$pageId}/review", ['decision' => 'approve'])->assertOk();

    // CMS collections + scheduled publishing command.
    $collectionId = $this->postJson("{$base}/{$siteId}/collections", [
        'name' => 'Blog', 'slug' => 'blog', 'description' => 'Updates and guides',
    ])->assertCreated()->json('data.id');

    $entryId = $this->postJson("{$base}/{$siteId}/collections/{$collectionId}/entries", [
        'title' => 'Launch Day',
        'summary' => 'Our story',
        'body' => 'We launched cleanly.',
        'status' => 'scheduled',
        'publish_at' => now()->subMinute()->toIso8601String(),
    ])->assertCreated()->json('data.id');

    Artisan::call('websites:publish-scheduled');
    expect(WebsiteCollectionEntry::query()->findOrFail($entryId)->status)->toBe('published');

    // Privacy-aware public analytics ingest (no cookies/IP/UA) + dashboard query.
    $this->postJson("/api/v1/website-analytics/{$slug}", ['path' => '/?utm_source=ignored', 'referrer' => 'https://Search.Example.org/result?q=secret'])->assertNoContent();
    $this->postJson("/api/v1/website-analytics/{$slug}", ['path' => '/', 'referrer' => 'https://search.example.org/other'])->assertNoContent();

    $analytics = $this->getJson("{$base}/{$siteId}/analytics?days=7")->assertOk()->json('data');
    expect($analytics['total_views'])->toBe(2)
        ->and($analytics['top_paths'][0]['path'])->toBe('/')
        ->and($analytics['top_referrers'][0]['host'])->toBe('search.example.org');

    // Handover ZIP export excludes secrets & form PII and includes CMS + static HTML.
    $resp = $this->get("{$base}/{$siteId}/export")->assertOk();
    $files = ZipWriter::read($resp->getContent());
    expect($files)->toHaveKeys(['README.txt', 'handover.json', 'site/assets/site.css', 'site/index.html'])
        ->and($files['handover.json'])->toContain('Launch Day')
        ->and($files['handover.json'])->not->toContain('encrypted_hosting_token');
});

it('supports review assignment, SLA tracking, theme tags, and enforces neutral review-request campaigns', function (): void {
    $lp = "/api/v1/workspaces/{$this->ws->id}/local-presence";
    $connId = $this->postJson("{$lp}/connections", ['provider' => 'fixture', 'attestation' => true])->assertCreated()->json('data.id');
    $locId = GbpLocation::query()->where('connection_id', $connId)->where('verified', true)->firstOrFail()->id;

    $this->patchJson("{$lp}/locations/{$locId}", ['managed' => true, 'reply_sla_hours' => 12])->assertOk()->assertJsonPath('data.reply_sla_hours', 12);
    $reviewId = GbpReview::query()->where('location_id', $locId)->firstOrFail()->id;

    $updated = $this->patchJson("{$lp}/reviews/{$reviewId}", [
        'assigned_to' => $this->owner->id,
        'themes' => ['Service', 'Wait Time', 'service'],
    ])->assertOk()->json('data');
    expect($updated['assigned_to'])->toBe($this->owner->id)
        ->and($updated['themes'])->toBe(['service', 'wait time']);

    // Incentivized / gated campaigns are strictly rejected.
    $this->postJson("{$lp}/campaigns", [
        'location_id' => $locId,
        'name' => 'Incentive',
        'message' => 'Leave a review and get a 10% discount voucher!',
        'review_url' => 'https://g.page/r/example',
    ])->assertUnprocessable();

    $this->postJson("{$lp}/campaigns", [
        'location_id' => $locId,
        'name' => 'Gated',
        'message' => 'Leave a 5-star review only if you are happy!',
        'review_url' => 'https://g.page/r/example',
    ])->assertUnprocessable();

    $campaignId = $this->postJson("{$lp}/campaigns", [
        'location_id' => $locId,
        'name' => 'Honest feedback',
        'message' => 'Thank you for visiting. Feel free to share your honest feedback with us.',
        'review_url' => 'https://g.page/r/example',
        'status' => 'active',
    ])->assertCreated()->json('data.id');

    $this->getJson("{$lp}/campaigns")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.fixture_only', true);
    $this->patchJson("{$lp}/campaigns/{$campaignId}", ['sent_count' => 5])->assertOk()->assertJsonPath('data.sent_count', 5);
    $this->deleteJson("{$lp}/campaigns/{$campaignId}")->assertNoContent();
});

it('filters growth activity by brand, aggregates AI/hosting/WhatsApp record-only costs, and registers cross-service triggers', function (): void {
    $brandA = $this->postJson("/api/v1/workspaces/{$this->ws->id}/brands", ['name' => 'Brand A'])->assertCreated()->json('data.id');
    $brandB = $this->postJson("/api/v1/workspaces/{$this->ws->id}/brands", ['name' => 'Brand B'])->assertCreated()->json('data.id');

    $siteA = $this->postJson("/api/v1/workspaces/{$this->ws->id}/websites", ['name' => 'Site A', 'site_type' => 'business', 'brand_id' => $brandA])->assertCreated()->json('data.id');
    $siteB = $this->postJson("/api/v1/workspaces/{$this->ws->id}/websites", ['name' => 'Site B', 'site_type' => 'business', 'brand_id' => $brandB])->assertCreated()->json('data.id');

    $filtered = $this->getJson("/api/v1/workspaces/{$this->ws->id}/growth/activity?brand={$brandA}")->assertOk()->json('data');
    $subjectIds = collect($filtered)->pluck('subject_id')->all();
    expect($subjectIds)->toContain($siteA)->not->toContain($siteB);

    ProviderCosts::aiTextCompleted($this->ws->id, 'job-1', 'openai', 5000, false);
    ProviderCosts::aiImageCompleted($this->ws->id, 'img-1', 'openai', false);
    $costs = $this->getJson("/api/v1/workspaces/{$this->ws->id}/growth/costs?days=30")->assertOk()->json('data');
    expect($costs['estimated'])->toBeTrue()
        ->and($costs['total_micros'])->toBe(45000)
        ->and(count($costs['lines']))->toBe(2);

    // Billing managers only.
    $viewer = addMember($this->ws, ['viewer']);
    $this->actingAs($viewer)->getJson("/api/v1/workspaces/{$this->ws->id}/growth/costs")->assertForbidden();

    expect(Catalog::TRIGGERS)->toHaveKeys(['website.release_deployed', 'website.form_submitted', 'gbp.review_received']);
});
