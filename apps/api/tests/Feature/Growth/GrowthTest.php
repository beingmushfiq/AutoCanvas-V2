<?php

declare(strict_types=1);

use App\Modules\Growth\Domain\ProviderCost;
use App\Modules\LocalPresence\Domain\GbpLocation;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\WhatsApp\Application\Sender;
use App\Modules\WhatsApp\Domain\WaMessage;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    config(['features.growth' => true, 'features.website' => true, 'features.gbp' => true, 'features.whatsapp' => true, 'whatsapp.provider' => 'simulated', 'website.providers' => ['simulated']]);
    [$this->owner, $this->ws] = orgOwner(name: 'Harbour');
    $this->actingAs($this->owner);
    $this->brand = createBrand($this, $this->ws, 'Harbour Coffee')['id'];
    $this->base = "/api/v1/workspaces/{$this->ws->id}/growth";
    $w = "/api/v1/workspaces/{$this->ws->id}";
    $this->site = $this->postJson("{$w}/websites", ['name' => 'Harbour site', 'site_type' => 'business', 'brand_id' => $this->brand])->assertCreated()->json('data.id');
    $this->number = $this->postJson("{$w}/whatsapp/numbers", ['provider' => 'simulated', 'name' => 'Harbour WA', 'brand_id' => $this->brand])->assertCreated()->json('data.id');
    $this->postJson("{$w}/local-presence/connections", ['provider' => 'fixture', 'attestation' => true])->assertCreated();
    $this->location = GbpLocation::query()->where('verified', true)->orderBy('title')->firstOrFail();
    $this->patchJson("{$w}/local-presence/locations/{$this->location->id}", ['managed' => true, 'brand_id' => $this->brand])->assertOk();
});

it('stays hidden when the feature is off', function (): void {
    config(['features.growth' => false]);
    $this->getJson("{$this->base}/map")->assertNotFound();
});

it('maps a brand\'s channels across services, only showing what each person may see', function (): void {
    $map = $this->getJson("{$this->base}/map")->assertOk()->json('data');
    $brand = collect($map['brands'])->firstWhere('id', $this->brand);
    expect($map['services'])->toContain('website', 'whatsapp_number', 'gbp_location')
        ->and(collect($brand['channels']['website'])->pluck('title')->all())->toBe(['Harbour site'])
        ->and($brand['channels']['whatsapp_number'][0]['id'])->toBe($this->number)
        ->and($brand['channels']['gbp_location'][0]['status'])->toBe('managed');

    // A contributor can't see WhatsApp or locations, so the map leaves them out entirely.
    $writer = addMember($this->ws, ['contributor']);
    $limited = $this->actingAs($writer)->getJson("{$this->base}/map")->assertOk()->json('data');
    expect($limited['services'])->not->toContain('whatsapp_number')->not->toContain('gbp_location')->toContain('website')
        ->and(collect($limited['brands'])->firstWhere('id', $this->brand)['channels'])->not->toHaveKey('whatsapp_number');

    // Switching a service off removes it from the map.
    config(['features.gbp' => false]);
    expect($this->actingAs($this->owner)->getJson("{$this->base}/map")->json('data.services'))->not->toContain('gbp_location');
});

it('plans across services by reference, with live state and no cross-tenant references', function (): void {
    $plan = $this->postJson("{$this->base}/plans", ['name' => 'Spring launch', 'brand_id' => $this->brand, 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-31', 'goal' => 'More weekday visits'])
        ->assertCreated()->json('data.id');
    $this->postJson("{$this->base}/plans", ['name' => 'Backwards', 'starts_on' => '2027-03-10', 'ends_on' => '2027-03-01'])->assertUnprocessable();

    $this->postJson("{$this->base}/plans/{$plan}/items", ['service' => 'website', 'ref_id' => $this->site, 'note' => 'Landing page'])->assertCreated();
    $this->postJson("{$this->base}/plans/{$plan}/items", ['service' => 'gbp_location', 'ref_id' => $this->location->id])->assertCreated();
    $this->postJson("{$this->base}/plans/{$plan}/items", ['service' => 'website', 'ref_id' => $this->site])->assertConflict();
    $this->postJson("{$this->base}/plans/{$plan}/items", ['service' => 'whatsapp_number', 'ref_id' => $this->number])->assertUnprocessable(); // a channel, not plan work

    [$other, $ws2] = orgOwner(name: 'Rival');
    $foreign = $this->actingAs($other)->postJson("/api/v1/workspaces/{$ws2->id}/websites", ['name' => 'Rival site', 'site_type' => 'business'])->json('data.id');
    $this->actingAs($this->owner)->postJson("{$this->base}/plans/{$plan}/items", ['service' => 'website', 'ref_id' => $foreign])->assertUnprocessable();

    $detail = $this->getJson("{$this->base}/plans/{$plan}")->assertOk()->json('data');
    expect($detail['items'])->toHaveCount(2)->and($detail['items'][0]['object']['title'])->toBe('Harbour site')->and($detail['items'][0]['object']['status'])->toBe('not_published');

    // People who can't see a service see that an item exists, but not what it is.
    $writer = addMember($this->ws, ['contributor']);
    $items = $this->actingAs($writer)->getJson("{$this->base}/plans/{$plan}")->assertOk()->json('data.items');
    expect(collect($items)->firstWhere('service', 'gbp_location'))->toMatchArray(['state' => 'hidden', 'object' => null]);
    $this->postJson("{$this->base}/plans", ['name' => 'Nope'])->assertForbidden();
});

it('shows asset rights and where assets are used', function (): void {
    $asset = readyMedia($this, $this->ws, pngBytes(), 'image/png', 'unknown');
    MediaAsset::query()->whereKey($asset)->update(['alt_text' => 'Our cafe', 'brand_id' => $this->brand]);
    $page = $this->postJson("/api/v1/workspaces/{$this->ws->id}/websites/{$this->site}/pages", ['path' => '/', 'title' => 'Home', 'sections' => [['type' => 'image', 'image_id' => $asset]]])->assertCreated();
    $row = collect($this->getJson("{$this->base}/assets?brand={$this->brand}")->assertOk()->json('data'))->firstWhere('id', $asset);
    expect($row['rights_status'])->toBe('unknown')->and($row['used_in'])->toBe(['content' => 0, 'website_pages' => 1])->and($row['ugc_licence'])->toBeNull();
});

it('collects activity across services without leaking details', function (): void {
    $events = $this->getJson("{$this->base}/activity")->assertOk()->json('data');
    expect(collect($events)->pluck('action')->all())->toContain('website.project_created', 'gbp.connected')
        ->and($events[0])->not->toHaveKey('metadata');

    $writer = addMember($this->ws, ['contributor']);
    $mine = $this->actingAs($writer)->getJson("{$this->base}/activity")->assertOk()->json('data');
    expect(collect($mine)->pluck('service')->unique()->values()->all())->not->toContain('gbp_location')->not->toContain('whatsapp_campaign');
    expect($this->getJson("{$this->base}/activity?service=gbp_location")->json('data'))->toBe([]);
});

it('reports metrics per service with their own definitions, never added together', function (): void {
    $this->getJson("{$this->base}/metrics?days=14")->assertUnprocessable();
    $data = $this->getJson("{$this->base}/metrics?days=30&brand={$this->brand}")->assertOk()->json('data');
    $groups = collect($data['groups'])->keyBy('service');
    expect($groups->keys()->all())->toContain('content', 'whatsapp', 'website', 'reviews')
        ->and(collect($groups['reviews']['metrics'])->firstWhere('key', 'reviews_received')['source'])->toBe('fixture')
        ->and(collect($groups['whatsapp']['metrics'])->firstWhere('key', 'business_delivered')['source'])->toBe('simulated')
        ->and(collect($groups['content']['metrics'])->firstWhere('key', 'impressions')['comparable'])->toBeFalse()
        ->and($data)->not->toHaveKey('total');
    foreach ($groups as $g) {
        foreach ($g['metrics'] as $m) {
            expect($m['definition'])->not->toBe('');
        }
    }
});

it('records estimated provider costs once and shows them only to billing managers', function (): void {
    $s = ['owner' => $this->owner, 'ws' => $this->ws, 'base' => "/api/v1/workspaces/{$this->ws->id}/whatsapp", 'number' => $this->number];
    $contact = waContactWithConsent($this, $s);
    $template = waApprovedTemplate($this, $s);
    $conversation = $this->postJson("{$s['base']}/conversations", ['contact_id' => $contact, 'phone_number_id' => $this->number])->assertCreated()->json('data.id');
    $this->postJson("{$s['base']}/conversations/{$conversation}/messages", ['kind' => 'template', 'template_id' => $template, 'variables' => ['Sam']])->assertSuccessful();
    $message = WaMessage::query()->where('direction', 'out')->whereNotNull('category')->firstOrFail();
    expect($message->status)->toBe('delivered');

    // Repeated delivery reports don't count twice.
    app(Sender::class)->applyStatus($message, 'read', null, now());
    expect(ProviderCost::query()->count())->toBe(1);
    $cost = ProviderCost::query()->firstOrFail();
    expect($cost->simulated)->toBeTrue()->and($cost->unit_cost_micros)->toBe(0)->and($cost->item)->toBe('marketing message');

    $usage = $this->getJson("{$this->base}/usage")->assertOk()->json('data');
    expect($usage['costs']['placeholder'])->toBeTrue()->and($usage['costs']['lines'][0]['quantity'])->toBe(1)
        ->and(collect($usage['entitlements'])->firstWhere('key', 'brands')['used'])->toBe(1);

    $editor = addMember($this->ws, ['editor']);
    expect($this->actingAs($editor)->getJson("{$this->base}/usage")->assertOk()->json('data.costs'))->toBeNull();
});
