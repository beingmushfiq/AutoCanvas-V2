<?php

declare(strict_types=1);

use App\Modules\Advertising\Domain\AdvertisingConversionEvent;
use App\Modules\Advertising\Domain\AdvertisingLead;
use App\Modules\Crm\Domain\CrmContact;

beforeEach(function (): void {
    config(['features.advertising' => true, 'features.crm' => true]);
});

it('requires consent_basis for customer_list audiences and enforces Meta v27.0 lookalike_spec restrictions', function (): void {
    [$owner, $ws] = orgOwner();

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/audiences", [
            'provider' => 'meta',
            'name' => 'VIP Buyers',
            'audience_type' => 'customer_list',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'advertising.consent_basis_required');

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/audiences", [
            'provider' => 'meta',
            'name' => 'VIP Buyers',
            'audience_type' => 'customer_list',
            'consent_basis' => 'Explicit marketing opt-in collected at checkout',
        ])
        ->assertCreated();

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/audiences", [
            'provider' => 'meta',
            'name' => 'BD Lookalike',
            'audience_type' => 'lookalike',
            'lookalike_spec' => ['country' => 'BD', 'ratio' => 0.01],
        ])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'advertising.meta_v27_lookalike_spec');
});

it('hashes conversion event PII with SHA-256 only with consent, deduplicates events, and builds UTM URLs', function (): void {
    [$owner, $ws] = orgOwner();

    // Without consent: no PII hashes stored
    $noConsent = $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/tracking/events", [
            'provider' => 'meta',
            'event_id' => 'evt_no_consent',
            'event_name' => 'Purchase',
            'email' => 'Alice@Example.com',
            'consent_granted' => false,
        ])
        ->assertCreated()
        ->assertJsonPath('data.email_sha256', null);
    expect($noConsent->json('data.phone_sha256'))->toBeNull();

    // With consent: normalized SHA-256 stored; raw email/phone NEVER persisted
    $evt = $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/tracking/events", [
            'provider' => 'google',
            'event_id' => 'evt_purchase_1',
            'event_name' => 'Purchase',
            'value_minor' => 4900,
            'currency' => 'USD',
            'email' => '  Alice@Example.com ',
            'phone' => '+880 1711-000111',
            'consent_granted' => true,
        ])
        ->assertCreated();

    expect($evt->json('data.email_sha256'))->toBe(hash('sha256', 'alice@example.com'))
        ->and($evt->json('data.phone_sha256'))->toBe(hash('sha256', '8801711000111'));

    $stored = AdvertisingConversionEvent::query()->findOrFail($evt->json('data.id'));
    expect(json_encode($stored->getAttributes()))->not->toContain('alice@example.com');

    // Duplicate event_id rejected
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/tracking/events", [
            'provider' => 'google',
            'event_id' => 'evt_purchase_1',
            'event_name' => 'Purchase',
        ])
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'advertising.duplicate_event');

    // UTM builder
    $utm = $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/tracking/utm", [
            'base_url' => 'https://example.com/landing',
            'utm_source' => 'meta',
            'utm_medium' => 'paid_social',
            'utm_campaign' => 'winter_sale',
        ])
        ->assertOk();

    expect((string) $utm->json('data.url'))
        ->toContain('utm_source=meta')
        ->toContain('utm_campaign=winter_sale');
});

it('updates ad lead pipeline and syncs eligible leads into canonical CRM via CrmSyncPort', function (): void {
    [$owner, $ws] = orgOwner();

    $lead = AdvertisingLead::query()->create([
        'workspace_id' => $ws->id,
        'provider' => 'meta',
        'external_lead_id' => 'meta_lead_42',
        'full_name' => 'Rafiq Hasan',
        'email' => 'rafiq@example.com',
        'phone' => '+8801711223344',
        'form_name' => 'B2B Demo Form',
        'status' => 'new',
        'submitted_at' => now(),
    ]);

    $this->actingAs($owner)
        ->patchJson("/api/v1/workspaces/{$ws->id}/advertising/leads/{$lead->id}", [
            'status' => 'qualified',
            'notes' => 'Requested enterprise quote.',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'qualified');

    $synced = $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/leads/{$lead->id}/sync-crm")
        ->assertOk();

    $crmId = (string) $synced->json('data.crm_contact_id');
    expect($crmId)->not->toBe('');

    $contact = CrmContact::query()->findOrFail($crmId);
    expect($contact->email_normalized)->toBe('rafiq@example.com')
        ->and($contact->source)->toBe('advertising_meta');
});
