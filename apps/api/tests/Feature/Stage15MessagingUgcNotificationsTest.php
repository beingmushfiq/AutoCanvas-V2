<?php

declare(strict_types=1);

use App\Modules\Ugc\Domain\UgcDeliverable;
use App\Modules\WhatsApp\Domain\WaFlow;
use App\Modules\WhatsApp\Domain\WaNumber;

it('supports WhatsApp internal notes, saved replies, AI suggestions and flow business hours', function (): void {
    $s = waSetup($this);
    $ws = $s['ws'];
    $wa = "/api/v1/workspaces/{$ws->id}/whatsapp";
    $brand = approvedBrand($this, $ws, 'WA Brand');
    WaNumber::query()->whereKey($s['number'])->update(['brand_id' => $brand]);

    $contact = $this->postJson("{$wa}/contacts", ['wa_id' => '+447700900777', 'name' => 'Nadia'])->assertCreated()->json('data.id');
    $conv = $this->postJson("{$wa}/conversations", ['contact_id' => $contact, 'phone_number_id' => $s['number']])->assertCreated()->json('data.id');

    $note = $this->postJson("{$wa}/conversations/{$conv}/notes", ['body' => 'VIP customer, escalate to manager.'])
        ->assertCreated()->json('data');
    expect($note['body'])->toBe('VIP customer, escalate to manager.');
    $this->getJson("{$wa}/conversations/{$conv}/notes")->assertOk()->assertJsonCount(1, 'data');

    $reply = $this->postJson("{$wa}/saved-replies", ['title' => 'Greeting', 'shortcut' => 'hi', 'body' => 'Hello! How can we help today?'])
        ->assertCreated()->json('data');
    $this->getJson("{$wa}/saved-replies")->assertOk()->assertJsonCount(1, 'data');
    $this->deleteJson("{$wa}/saved-replies/{$reply['id']}")->assertNoContent();

    $suggest = $this->postJson("{$wa}/conversations/{$conv}/suggest", ['provider' => 'simulated', 'billing_mode' => 'auto'])
        ->assertStatus(202)->json('data.generation_id');
    $gen = $this->getJson("/api/v1/workspaces/{$ws->id}/ai/generations/{$suggest}")->assertOk()->json('data');
    expect($gen['task_type'])->toBe('reply')->and($gen['outputs'])->not->toBeEmpty();

    $flow = $this->postJson("{$wa}/flows", [
        'phone_number_id' => $s['number'],
        'name' => 'Business hours flow',
        'keywords' => ['hours'],
        'steps' => [['type' => 'message', 'text' => 'We are open!']],
        'business_hours' => ['start' => '09:00', 'end' => '18:00', 'timezone' => 'Asia/Dhaka', 'days' => [1, 2, 3, 4, 5]],
    ])->assertCreated()->json('data');
    expect(WaFlow::query()->findOrFail($flow['id'])->name)->toBe('Business hours flow');
});

it('lists expiring UGC licences, approved videos and deliverable usage records', function (): void {
    $s = ugcSetup($this);
    $ws = $s['ws'];
    $ugc = "/api/v1/workspaces/{$ws->id}/ugc";
    ugcJoin($this, $s);
    ugcLicence($this, $s, ['ends_on' => now()->addDays(5)->toDateString()]);

    $expiring = $this->actingAs($s['owner'])->getJson("{$ugc}/rights/expiring?days=30")
        ->assertOk()->json('data');
    expect($expiring)->toHaveCount(1)->and($expiring[0]['status'])->toBe('expiring_soon');

    $videos = $this->actingAs($s['owner'])->getJson("{$ugc}/library/videos")->assertOk()->json('data');
    expect($videos)->toBeArray();

    $del = UgcDeliverable::query()->create([
        'workspace_id' => $ws->id, 'campaign_id' => $s['campaign'], 'creator_id' => $s['creator'],
        'title' => 'Hero video', 'status' => 'approved', 'content_class' => 'creator_shot',
    ]);
    $this->actingAs($s['owner'])->getJson("{$ugc}/deliverables/{$del->id}/usage")
        ->assertOk()->assertJsonPath('data', []);
});
