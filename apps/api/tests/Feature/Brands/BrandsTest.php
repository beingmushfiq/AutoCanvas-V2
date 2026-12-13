<?php

declare(strict_types=1);

use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\Brands\Domain\BrandProfileVersion;
use App\Modules\Media\Domain\MediaAsset;

beforeEach(function (): void {
    [$this->owner, $this->ws] = orgOwner();
    $this->actingAs($this->owner);
    $this->base = "/api/v1/workspaces/{$this->ws->id}/brands";
});

it('creates a brand with an empty first draft and audits it', function (): void {
    $brand = createBrand($this, $this->ws);

    expect($brand['slug'])->toBe('northwind-coffee')
        ->and($brand['status'])->toBe('active')
        ->and($brand['approved_profile'])->toBeNull()
        ->and($brand['draft_profile']['version'])->toBe(1)
        ->and($brand['draft_profile']['revision'])->toBe(1)
        ->and($brand['draft_profile']['profile']['voice']['tone'])->toBe([]);
    expect(AuditEvent::query()->where('action', 'brand.created')->exists())->toBeTrue();
    expect(createBrand($this, $this->ws)['slug'])->toBe('northwind-coffee-2');
});

it('lets viewers read brands but not change them', function (): void {
    $brand = createBrand($this, $this->ws);
    $viewer = addMember($this->ws, ['viewer']);

    $this->actingAs($viewer)->getJson($this->base)->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($viewer)->getJson("{$this->base}/{$brand['id']}")->assertOk();
    $this->actingAs($viewer)->postJson($this->base, ['name' => 'Mine'])
        ->assertForbidden()->assertJsonPath('error.details.permission', 'brand.manage');
    $this->actingAs($viewer)->putJson("{$this->base}/{$brand['id']}/profile/draft", ['revision' => 1, 'profile' => []])
        ->assertForbidden();
});

it('saves drafts with conflict detection', function (): void {
    $brand = createBrand($this, $this->ws);
    $url = "{$this->base}/{$brand['id']}/profile/draft";

    $saved = $this->putJson($url, ['revision' => 1, 'profile' => ['positioning' => 'Ethical coffee for busy people', 'voice' => ['tone' => ['warm', 'direct']]]])
        ->assertOk()->json('data');
    expect($saved['revision'])->toBe(2)->and($saved['profile']['voice']['tone'])->toBe(['warm', 'direct']);

    // A second editor still holding revision 1 must not overwrite the change.
    $this->putJson($url, ['revision' => 1, 'profile' => ['positioning' => 'Overwrite']])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'brand.draft_conflict')
        ->assertJsonPath('error.details.current_revision', 2);
});

it('validates the profile document', function (): void {
    $brand = createBrand($this, $this->ws);

    $this->putJson("{$this->base}/{$brand['id']}/profile/draft", ['revision' => 1, 'profile' => [
        'rules' => [['type' => 'magic', 'text' => '', 'severity' => 'block']],
        'goals' => array_fill(0, 21, 'g'),
        'competitors' => [['name' => 'X', 'url' => 'javascript:alert(1)']],
    ]])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => [
        'profile.rules.0.type', 'profile.rules.0.text', 'profile.goals', 'profile.competitors.0.url',
    ]]]]);
});

it('blocks approval until facts from outside sources are confirmed', function (): void {
    $brand = createBrand($this, $this->ws);
    $url = "{$this->base}/{$brand['id']}/profile/draft";
    $claims = fn (bool $confirmed) => ['products' => [['name' => 'Cold brew', 'claims' => [
        ['text' => 'Hand roasted', 'source' => 'manual', 'confirmed' => false],
        ['text' => 'Fairtrade certified', 'source' => 'website', 'source_url' => 'https://northwind.example/about', 'confirmed' => $confirmed],
    ]]]];

    $draft = $this->putJson($url, ['revision' => 1, 'profile' => $claims(false)])->assertOk()->json('data');
    // Facts a person typed in are confirmed by definition; the website fact is not.
    expect($draft['profile']['products'][0]['claims'][0]['confirmed'])->toBeTrue()->and($draft['unconfirmed_facts'])->toBe(1);

    $this->postJson("{$url}/approve", ['revision' => 2])
        ->assertStatus(422)->assertJsonPath('error.code', 'brand.unconfirmed_facts')->assertJsonPath('error.details.unconfirmed_facts', 1);

    $this->putJson($url, ['revision' => 2, 'profile' => $claims(true)])->assertOk();
    $this->postJson("{$url}/approve", ['revision' => 3])->assertOk()->assertJsonPath('data.status', 'approved');
});

it('keeps approved versions as immutable history', function (): void {
    $brand = createBrand($this, $this->ws);
    $url = "{$this->base}/{$brand['id']}/profile/draft";

    $this->postJson("{$url}/approve", ['revision' => 1])->assertOk();
    $v1 = BrandProfileVersion::query()->where('brand_id', $brand['id'])->where('version', 1)->firstOrFail();

    // Editing after approval starts version 2 from scratch-of-the-approved state.
    $this->putJson($url, ['revision' => 0, 'profile' => ['mission' => 'Better mornings']])->assertOk()->assertJsonPath('data.version', 2);
    $this->postJson("{$url}/approve", ['revision' => 1])->assertOk();

    $show = $this->getJson("{$this->base}/{$brand['id']}")->assertOk()->json('data');
    expect($show['approved_profile']['version'])->toBe(2)
        ->and($show['approved_profile']['profile']['mission'])->toBe('Better mornings')
        ->and($show['draft_profile'])->toBeNull();
    expect($v1->fresh()?->status)->toBe('superseded');
    expect(collect($this->getJson("{$this->base}/{$brand['id']}/profile/versions")->json('data'))->pluck('status')->all())
        ->toBe(['approved', 'superseded']);

    expect(fn () => $v1->fresh()?->update(['profile' => ['mission' => 'tampered']]))->toThrow(LogicException::class);
    expect(fn () => $v1->fresh()?->delete())->toThrow(LogicException::class);
});

it('discards a draft without touching the approved profile', function (): void {
    $brand = createBrand($this, $this->ws);
    $url = "{$this->base}/{$brand['id']}/profile/draft";
    $this->postJson("{$url}/approve", ['revision' => 1])->assertOk();
    $this->putJson($url, ['revision' => 0, 'profile' => ['mission' => 'Draft idea']])->assertOk();

    $this->deleteJson($url)->assertNoContent();

    $show = $this->getJson("{$this->base}/{$brand['id']}")->json('data');
    expect($show['draft_profile'])->toBeNull()->and($show['approved_profile']['version'])->toBe(1);
});

it('archives brands and hides them from the default list', function (): void {
    $brand = createBrand($this, $this->ws);

    $this->patchJson("{$this->base}/{$brand['id']}", ['status' => 'archived'])->assertOk()->assertJsonPath('data.status', 'archived');

    $this->getJson($this->base)->assertJsonCount(0, 'data');
    $this->getJson("{$this->base}?status=archived")->assertJsonCount(1, 'data');
    expect(AuditEvent::query()->where('action', 'brand.archived')->exists())->toBeTrue();
});

it('only accepts a ready image from the same workspace as logo', function (): void {
    $brand = createBrand($this, $this->ws);
    [$other, $otherWs] = orgOwner(name: 'Other');
    $foreign = MediaAsset::query()->forceCreate([
        'workspace_id' => $otherWs->id, 'storage_key' => 'x/1', 'filename' => 'x.png', 'declared_mime' => 'image/png',
        'size_bytes' => 10, 'status' => 'ready',
    ]);

    $this->patchJson("{$this->base}/{$brand['id']}", ['logo_asset_id' => $foreign->id])
        ->assertStatus(422)->assertJsonPath('error.code', 'brand.invalid_logo');
});
