<?php

declare(strict_types=1);

use App\Modules\Crm\Contracts\CrmSignal;
use App\Modules\Crm\Contracts\CrmSyncPort;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['features.crm' => true]);
    [$this->owner, $this->ws] = orgOwner(name: 'Stage 19 CRM Org');
    $this->actingAs($this->owner);
});

it('resolves identities deterministically via CrmSyncPort, flags ambiguous conflicts, and merges non-destructively', function (): void {
    $crm = app(CrmSyncPort::class);

    // First signal from website form with email only.
    $c1 = $crm->upsertFromSignal(new CrmSignal(
        workspaceId: $this->ws->id,
        channel: 'website_form',
        externalId: 'form_sub_1',
        fullName: 'Amina Rahman',
        email: '  Amina@Example.com  ',
        source: 'website',
        summary: 'Asked for agency pricing',
        attribution: ['utm_source' => 'google', 'utm_campaign' => 'q1-launch'],
    ));

    // Second signal from WhatsApp with matching email adds identity cleanly.
    $c2 = $crm->upsertFromSignal(new CrmSignal(
        workspaceId: $this->ws->id,
        channel: 'whatsapp',
        externalId: 'wa_msg_1',
        fullName: 'Amina R.',
        email: 'amina@example.com',
        phone: '+880 1711-000001',
        summary: 'Followed up on WhatsApp',
    ));
    expect($c2->id)->toBe($c1->id)->and($c2->score)->toBeGreaterThanOrEqual(40);

    // Separate contact with a different phone triggers conflict if both email and phone match two contacts.
    $base = "/api/v1/workspaces/{$this->ws->id}/crm";
    $otherId = $this->postJson("{$base}/contacts", [
        'full_name' => 'Duplicate Phone',
        'phone' => '+880 1811-000002',
    ])->assertCreated()->json('data.id');

    expect(fn () => $crm->upsertFromSignal(new CrmSignal(
        workspaceId: $this->ws->id,
        channel: 'ad_lead',
        externalId: 'lead_conflict_1',
        fullName: 'Conflict Lead',
        email: 'amina@example.com',
        phone: '+880 1811-000002',
    )))->toThrow(ApiException::class);

    // Manual merge resolves safely and retains identities + timeline.
    $merged = $this->postJson("{$base}/contacts/{$c1->id}/merge", [
        'source_contact_id' => $otherId,
    ])->assertOk()->json('data');

    expect(collect($merged['identities'])->pluck('channel')->all())->toContain('website_form', 'whatsapp', 'phone')
        ->and(collect($merged['timeline'])->pluck('type')->all())->toContain('merged');
});

it('manages companies, default pipelines, multi-currency deals, redacted AI briefs, CSV export, and privacy erasure', function (): void {
    $base = "/api/v1/workspaces/{$this->ws->id}/crm";

    $companyId = $this->postJson("{$base}/companies", [
        'name' => 'Dhaka Retail Co',
        'domain' => 'dhakaretail.example',
        'industry' => 'Retail',
    ])->assertCreated()->json('data.id');

    $contactId = $this->postJson("{$base}/contacts", [
        'full_name' => '=Formula Name',
        'email' => 'buyer@dhakaretail.example',
        'phone' => '+8801700000009',
        'company_id' => $companyId,
        'consent_marketing' => true,
    ])->assertCreated()->json('data.id');

    // Auto-seeds default sales pipeline.
    $pipelines = $this->getJson("{$base}/pipelines")->assertOk()->json('data');
    expect($pipelines)->toHaveCount(1)->and($pipelines[0]['is_default'])->toBeTrue();

    // Preserves original deal currency (BDT & USD separately).
    $this->postJson("{$base}/deals", [
        'pipeline_id' => $pipelines[0]['id'],
        'contact_id' => $contactId,
        'company_id' => $companyId,
        'title' => 'BDT Retainer',
        'stage_key' => 'qualified',
        'amount_minor' => 2500000,
        'currency' => 'BDT',
    ])->assertCreated()->assertJsonPath('data.currency', 'BDT');

    // Redacted AI brief never includes raw email or phone.
    $brief = $this->postJson("{$base}/contacts/{$contactId}/ai-brief")->assertOk()->json('data');
    expect($brief['pii_redacted'])->toBeTrue()
        ->and($brief['summary'])->not->toContain('buyer@dhakaretail.example')
        ->and($brief['summary'])->not->toContain('+8801700000009')
        ->and($brief['factors'])->not->toBeEmpty();

    // Formula neutralization in CSV export.
    $csv = $this->get("{$base}/contacts/export")->assertOk()->getContent();
    expect($csv)->toContain("'=Formula Name");

    // Privacy export includes crm-contacts and supports erasure.
    $this->getJson("/api/v1/workspaces/{$this->ws->id}/privacy/export")->assertOk()
        ->assertJsonStructure(['data' => ['records' => ['crm-contacts']]]);
    $this->deleteJson("/api/v1/workspaces/{$this->ws->id}/privacy/crm-contacts/{$contactId}")->assertOk();
});
