<?php

declare(strict_types=1);

use App\Modules\Feed\Application\SourceSyncer;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Feed\Domain\FeedSource;
use App\Modules\SocialConnections\Domain\AccountCapability;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
    fakeDns();
    [$this->owner, $this->ws] = orgOwner();
    $this->actingAs($this->owner);
    $this->url = "/api/v1/workspaces/{$this->ws->id}/feed-sources";
});

it('follows an RSS feed and stores its items as plain text with provenance', function (): void {
    Http::fake(['news.example.org/feed' => Http::response(rssFeed(), 200, ['Content-Type' => 'application/rss+xml', 'ETag' => '"v1"'])]);

    $this->postJson($this->url, ['url' => 'news.example.org/feed'])
        ->assertCreated()->assertJsonPath('data.title', 'Coffee Trade News')->assertJsonPath('data.freshness', 'fresh')
        ->assertJsonPath('data.url', 'https://news.example.org/feed');

    $item = FeedItem::query()->where('canonical_url', 'https://news.example.org/cold-brew')->sole();
    expect($item->text_excerpt)->toBe('Cold brew is booming.')
        ->and($item->topics)->toBe(['coffee'])
        ->and($item->language)->toBe('en-us')
        ->and($item->fields_collected)->toContain('title', 'summary', 'link');
});

it('finds the feed linked from a website\'s home page', function (): void {
    Http::fake([
        'blog.example.org/' => Http::response('<html><head><link rel="alternate" type="application/rss+xml" href="/rss.xml"></head></html>', 200, ['Content-Type' => 'text/html']),
        'blog.example.org/rss.xml' => Http::response(rssFeed('Example Blog'), 200, ['Content-Type' => 'application/rss+xml']),
    ]);

    $this->postJson($this->url, ['url' => 'https://blog.example.org/'])
        ->assertCreated()->assertJsonPath('data.url', 'https://blog.example.org/rss.xml');
});

it('explains why an address can\'t be followed', function (): void {
    Http::fake([
        'plain.example.org/*' => Http::response('<html><body>No feed</body></html>', 200, ['Content-Type' => 'text/html']),
        'evil.example.org/*' => Http::response('<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY x "boom">]><rss><channel><title>&x;</title></channel></rss>', 200, ['Content-Type' => 'application/rss+xml']),
    ]);
    fakeDns(['intranet.example.org' => ['10.0.0.8']]);

    $this->postJson($this->url, ['url' => 'https://plain.example.org/'])->assertStatus(422)->assertJsonPath('error.details.reason', 'not_a_feed');
    $this->postJson($this->url, ['url' => 'https://evil.example.org/feed'])->assertStatus(422)->assertJsonPath('error.code', 'feed.fetch_failed');
    $this->postJson($this->url, ['url' => 'https://intranet.example.org/feed'])->assertStatus(422)->assertJsonPath('error.details.reason', 'blocked_address');
    expect(FeedSource::query()->count())->toBe(0);
});

it('refuses to follow the same feed twice', function (): void {
    Http::fake(['news.example.org/*' => Http::response(rssFeed(), 200, ['Content-Type' => 'application/rss+xml'])]);
    $this->postJson($this->url, ['url' => 'https://news.example.org/feed'])->assertCreated();

    $this->postJson($this->url, ['url' => 'https://NEWS.example.org/feed/'])->assertStatus(409)->assertJsonPath('error.code', 'feed.source_exists');
});

it('uses conditional requests and de-duplicates links across sources', function (): void {
    Http::fake(['news.example.org/feed' => Http::sequence()
        ->push(rssFeed(), 200, ['Content-Type' => 'application/rss+xml', 'ETag' => '"v1"'])
        ->push('', 304)]);
    $id = $this->postJson($this->url, ['url' => 'https://news.example.org/feed'])->assertCreated()->json('data.id');

    $source = FeedSource::query()->findOrFail($id);
    $source->update(['next_fetch_at' => now()->subMinute()]);
    app(SourceSyncer::class)->sync($source);
    Http::assertSent(fn ($r) => $r->hasHeader('If-None-Match', '"v1"'));

    // Another feed linking the same article (with tracking parameters) doesn't create a duplicate.
    seedFeed($this->ws, [['title' => 'Same story', 'url' => 'https://news.example.org/cold-brew?utm_source=x']]);
    expect(FeedItem::query()->count())->toBe(2);
});

it('backs off after failures and marks the source as failing', function (): void {
    Http::fake(['news.example.org/feed' => Http::sequence()->push(rssFeed(), 200, ['Content-Type' => 'application/rss+xml'])->whenEmpty(Http::response('', 500))]);
    $source = FeedSource::query()->findOrFail($this->postJson($this->url, ['url' => 'https://news.example.org/feed'])->json('data.id'));

    foreach (range(1, 5) as $n) {
        app(SourceSyncer::class)->sync($source->refresh());
    }

    $source->refresh();
    expect($source->status)->toBe('failing')
        ->and($source->last_error)->toBe('The site answered with an error (500).')
        ->and($source->next_fetch_at?->gt(now()->addHours(7)))->toBeTrue();
    $this->getJson($this->url)->assertJsonPath('data.0.freshness', 'failing');
});

it('turns connected accounts into sources and collects their posts', function (): void {
    connectTestNetwork($this, $this->owner, $this->ws);

    $feed = $this->getJson("/api/v1/workspaces/{$this->ws->id}/feed?mode=connected")->assertOk()->json();

    expect(collect($feed['data'])->pluck('source.title')->unique()->sort()->values()->all())->toBe(['Test Business Page', 'Test Creator Profile'])
        ->and($feed['data'][0]['is_simulated'])->toBeTrue()
        ->and($feed['data'][0]['metrics'][0]['definition'])->toContain('simulated');
});

it('tells people when a connected account doesn\'t allow reading posts', function (): void {
    connectTestNetwork($this, $this->owner, $this->ws);
    AccountCapability::query()->where('capability_key', 'feed.read_connected')
        ->update(['status' => 'scope_missing', 'reason' => 'Reconnect and allow: feed.read.']);

    $this->getJson("/api/v1/workspaces/{$this->ws->id}/feed?mode=connected")->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($this->url)->assertJsonPath('data.0.last_error', 'Reconnect and allow: feed.read.');
});

it('pauses, resumes and removes followed feeds; connected sources can only be paused', function (): void {
    $rss = seedFeed($this->ws);
    connectTestNetwork($this, $this->owner, $this->ws);
    $this->getJson($this->url)->assertOk();
    $connected = FeedSource::query()->where('kind', 'connected_account')->firstOrFail();

    $this->patchJson("{$this->url}/{$rss->id}", ['status' => 'paused'])->assertOk()->assertJsonPath('data.freshness', 'paused');
    $this->postJson("{$this->url}/{$rss->id}/refresh")->assertStatus(409);
    $this->deleteJson("{$this->url}/{$connected->id}")->assertStatus(422);
    $this->deleteJson("{$this->url}/{$rss->id}")->assertNoContent();
    expect(FeedItem::query()->where('feed_source_id', $rss->id)->count())->toBe(0);
});

it('lets only people who manage brands change sources', function (): void {
    $contributor = addMember($this->ws, ['contributor']);
    $this->actingAs($contributor)->getJson($this->url)->assertOk();
    $this->actingAs($contributor)->postJson($this->url, ['url' => 'https://news.example.org/feed'])
        ->assertForbidden()->assertJsonPath('error.details.permission', 'brand.manage');
});

it('asks to reconnect accounts connected before the network offered post reading', function (): void {
    connectTestNetwork($this, $this->owner, $this->ws);
    AccountCapability::query()->where('capability_key', 'feed.read_connected')->delete();

    $this->getJson("/api/v1/workspaces/{$this->ws->id}/feed")->assertOk();
    $this->getJson($this->url)
        ->assertJsonPath('data.0.freshness', 'failing')
        ->assertJsonPath('data.0.last_error', 'Reconnect this account to give AutoCanvas this permission.');
});
