<?php

declare(strict_types=1);

use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\Ugc\Domain\UgcCreator;
use App\Modules\WhatsApp\Domain\WaContact;
use Illuminate\Support\Str;

beforeEach(function (): void {
    [$this->owner, $this->workspace] = orgOwner(name: 'Privacy Co');

    $this->contact = WaContact::query()->create([
        'workspace_id' => $this->workspace->id,
        'wa_id' => '447700900123',
        'name' => 'Jamie Visitor',
        'tags' => [],
    ]);
    WaContact::query()->create([
        'workspace_id' => $this->workspace->id,
        'wa_id' => '447700900999',
        'name' => 'Sam Lead',
        'tags' => [],
    ]);
    $this->creator = UgcCreator::query()->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Robin Creator',
        'email' => 'robin@example.com',
        'languages' => [],
        'niches' => [],
    ]);
});

it('exports every personal-data record held for the workspace', function (): void {
    $response = $this->actingAs($this->owner)
        ->getJson("/api/v1/workspaces/{$this->workspace->id}/privacy/export")
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.counts.whatsapp-contacts', 2)
        ->assertJsonPath('data.counts.ugc-creators', 1)
        ->assertJsonPath('data.counts.website-form-submissions', 0)
        ->assertJsonPath('data.counts.gbp-reviews', 0);

    // The actual personal data is present in the dump.
    $names = collect($response->json('data.records.whatsapp-contacts'))->pluck('name');
    expect($names)->toContain('Jamie Visitor', 'Sam Lead');

    expect(AuditEvent::query()->where('action', 'privacy.exported')->exists())->toBeTrue();
});

it('erases a single personal-data record and audits it', function (): void {
    $this->actingAs($this->owner)
        ->deleteJson("/api/v1/workspaces/{$this->workspace->id}/privacy/whatsapp-contacts/{$this->contact->id}")
        ->assertOk()
        ->assertJsonPath('data.erased', true)
        ->assertJsonPath('data.id', $this->contact->id);

    expect(WaContact::query()->whereKey($this->contact->id)->exists())->toBeFalse();
    expect(WaContact::query()->where('workspace_id', $this->workspace->id)->count())->toBe(1);

    $event = AuditEvent::query()->where('action', 'privacy.record_erased')->first();
    expect($event)->not->toBeNull();
    expect($event?->subject_id)->toBe($this->contact->id);
});

it('rejects an unknown record as not found', function (): void {
    $this->actingAs($this->owner)
        ->deleteJson("/api/v1/workspaces/{$this->workspace->id}/privacy/ugc-creators/".Str::uuid7())
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
});

it('forbids a member without the privacy permissions', function (): void {
    $viewer = addMember($this->workspace, ['viewer']);

    $this->actingAs($viewer)
        ->getJson("/api/v1/workspaces/{$this->workspace->id}/privacy/export")
        ->assertForbidden()
        ->assertJsonPath('error.code', 'permission.denied');

    $this->actingAs($viewer)
        ->deleteJson("/api/v1/workspaces/{$this->workspace->id}/privacy/whatsapp-contacts/{$this->contact->id}")
        ->assertForbidden();

    // The record survives the forbidden attempt.
    expect(WaContact::query()->whereKey($this->contact->id)->exists())->toBeTrue();
});
