<?php

declare(strict_types=1);

use App\Modules\Feed\Domain\FeedItem;

beforeEach(function (): void {
    [$this->owner, $this->ws] = orgOwner();
    $this->actingAs($this->owner);
    $this->base = "/api/v1/workspaces/{$this->ws->id}/feed";
});

/** Approves a brand profile whose product and pillar names become ranking terms. */
function brandWithTerms($test, $ws): string
{
    $brand = createBrand($test, $ws, 'Northwind Coffee')['id'];
    $url = "/api/v1/workspaces/{$ws->id}/brands/{$brand}/profile/draft";
    $test->putJson($url, [
        'revision' => 1,
        'profile' => ['content_pillars' => [['name' => 'Cold brew']], 'products' => [['name' => 'Oat latte']]],
    ])->assertSuccessful();
    $test->postJson("{$url}/approve", ['revision' => 2])->assertOk();

    return $brand;
}

it('ranks brand-relevant posts first and explains why', function (): void {
    $brand = brandWithTerms($this, $this->ws);
    seedFeed($this->ws, [
        ['title' => 'Interest rates update', 'text' => 'Markets moved.', 'at' => now()->subMinutes(10)],
        ['title' => 'Why cold brew keeps growing', 'text' => 'Cafés report an oat latte boom too.', 'at' => now()->subHours(6)],
    ]);

    $feed = $this->getJson("{$this->base}?brand_id={$brand}")->assertOk()->json();
    expect($feed['data'][0]['title'])->toBe('Why cold brew keeps growing')
        ->and($feed['meta']['ranking_version'])->toBe('v1')
        ->and($feed['data'][0]['rank']['features']['brand'])->toEqual(1);

    $why = $this->getJson("{$this->base}/{$feed['data'][0]['id']}/explanation")->assertOk()->json('data');
    expect($why['sufficient_evidence'])->toBeTrue()
        ->and($why['reasons'][0])->toContain('“cold brew”')->toContain('Northwind Coffee')
        ->and(collect($why['features'])->sum('weight'))->toEqual(1);

    $other = $this->getJson("{$this->base}/{$feed['data'][1]['id']}/explanation")->json('data');
    expect($other['sufficient_evidence'])->toBeFalse();
});

it('learns from feedback, and forgets it on reset', function (): void {
    $source = seedFeed($this->ws, [['title' => 'A'], ['title' => 'B'], ['title' => 'C']]);
    [$a, $b] = FeedItem::query()->orderBy('title')->get()->all();

    $this->postJson("{$this->base}/{$a->id}/feedback", ['type' => 'hide'])->assertNoContent();
    $this->postJson("{$this->base}/{$b->id}/feedback", ['type' => 'more_like_this'])->assertNoContent();
    $titles = collect($this->getJson($this->base)->json('data'))->pluck('title')->all();
    expect($titles)->not->toContain('A');

    $c = FeedItem::query()->where('title', 'C')->sole();
    $why = $this->getJson("{$this->base}/{$c->id}/explanation")->json('data');
    expect($why['reasons'])->toContain("You or your team saved, or asked for more, posts from {$source->title}.");

    $this->postJson("{$this->base}/preferences/reset")->assertOk()->assertJsonPath('data.feedback_count', 0);
    expect(collect($this->getJson($this->base)->json('data'))->pluck('title'))->toContain('A');
});

it('keeps feedback personal but saves for the whole team', function (): void {
    seedFeed($this->ws, [['title' => 'Shared find']]);
    $item = FeedItem::query()->sole();
    $editor = addMember($this->ws, ['editor']);

    $this->postJson("{$this->base}/{$item->id}/feedback", ['type' => 'not_relevant'])->assertNoContent();
    $this->postJson("{$this->base}/{$item->id}/save")->assertNoContent();

    $this->actingAs($editor);
    $this->getJson($this->base)->assertJsonPath('data.0.title', 'Shared find')->assertJsonPath('data.0.saved', true)->assertJsonPath('data.0.my_feedback', []);
    $this->getJson("{$this->base}?mode=saved")->assertJsonCount(1, 'data');
});

it('matches topics people follow', function (): void {
    seedFeed($this->ws, [['title' => 'Latte art finals', 'topics' => ['latteart'], 'at' => now()->subHours(20)], ['title' => 'Other news', 'at' => now()->subHour()]]);
    $this->putJson("{$this->base}/preferences", ['topics' => ['LatteArt']])->assertOk()->assertJsonPath('data.topics', ['latteart']);

    expect($this->getJson($this->base)->json('data.0.title'))->toBe('Latte art finals');
});

it('filters and searches, and keeps saved views personal', function (): void {
    seedFeed($this->ws, [['title' => 'Espresso machines compared'], ['title' => 'Tea trends']]);
    $editor = addMember($this->ws, ['editor']);

    $this->getJson("{$this->base}?mode=following&q=espresso")->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Espresso machines compared');
    $this->getJson("{$this->base}?q=100%25")->assertJsonCount(0, 'data');

    $view = $this->postJson("{$this->base}/views", ['name' => 'Espresso', 'filters' => ['mode' => 'following', 'q' => 'espresso']])->assertCreated()->json('data');
    $this->postJson("{$this->base}/views", ['name' => 'Bad', 'filters' => ['mode' => 'everything']])->assertStatus(422);
    $this->actingAs($editor)->getJson("{$this->base}/views")->assertJsonCount(0, 'data');
    $this->actingAs($editor)->deleteJson("{$this->base}/views/{$view['id']}")->assertNotFound();
});

it('summarizes topics seen in collected items without claiming completeness', function (): void {
    seedFeed($this->ws, [['title' => 'One', 'topics' => ['coffee', 'menu']], ['title' => 'Two', 'topics' => ['coffee']]]);

    $res = $this->getJson("/api/v1/workspaces/{$this->ws->id}/discover/topics")->assertOk()->json();
    expect($res['data'][0])->toBe(['topic' => 'coffee', 'items' => 2, 'sources' => 1])
        ->and($res['meta'])->toMatchArray(['days' => 7, 'items_examined' => 2, 'sources' => 1, 'truncated' => false]);
});

it('lets viewers read but not save', function (): void {
    seedFeed($this->ws);
    $viewer = addMember($this->ws, ['viewer']);
    $item = FeedItem::query()->sole();

    $this->actingAs($viewer)->getJson($this->base)->assertOk()->assertJsonPath('data.0.available_actions', ['open_original', 'feedback']);
    $this->actingAs($viewer)->postJson("{$this->base}/{$item->id}/save")->assertForbidden();
});
