<?php

declare(strict_types=1);

use App\Modules\Ai\Application\OutputChecker;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Domain\Invitation;
use App\Modules\Ugc\Domain\UgcRevision;
use App\Modules\Ugc\Domain\UgcRightsGrant;
use App\Modules\Ugc\Notifications\UgcNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    config(['features.ugc' => true]);
});

it('hides the whole service while its feature flag is off', function (): void {
    [$owner, $ws] = orgOwner();
    config(['features.ugc' => false]);
    $this->actingAs($owner)->getJson("/api/v1/workspaces/{$ws->id}/ugc/campaigns")->assertNotFound();
    expect($this->getJson("/api/v1/workspaces/{$ws->id}")->json('data.features'))->not->toContain('ugc');
});

it('keeps a campaign from creators until the brief, budget, deadline and rights are complete', function (): void {
    [$owner, $ws] = orgOwner();
    $this->actingAs($owner);
    $brand = createBrand($this, $ws)['id'];
    $base = "/api/v1/workspaces/{$ws->id}/ugc";
    $draft = $this->postJson("{$base}/campaigns", ['brand_id' => $brand, 'name' => 'Draft'])->assertCreated()->json('data');

    expect($draft['missing'])->toBe(['objective', 'audience', 'product', 'deliverables', 'budget', 'deadline', 'rights.channels', 'rights.territories', 'rights.term_days']);
    $this->postJson("{$base}/campaigns/{$draft['id']}/open")->assertStatus(422)->assertJsonPath('error.code', 'ugc.brief_incomplete');
    $this->patchJson("{$base}/campaigns/{$draft['id']}", ugcBrief($brand, ['budget' => 0]))->assertOk()->assertJsonPath('data.missing', ['budget']);
    $this->patchJson("{$base}/campaigns/{$draft['id']}", ['budget' => 90000])->assertOk();
    $this->postJson("{$base}/campaigns/{$draft['id']}/open")->assertOk()->assertJsonPath('data.status', 'open');
    $this->patchJson("{$base}/campaigns/{$draft['id']}", ['objective' => ''])->assertStatus(422);
});

it('invites creators with a Creator role that takes no team seat', function (): void {
    $s = ugcSetup($this);
    $base = $s['base'];
    $newcomer = $this->postJson("{$base}/creators", ['name' => 'Ola Frame', 'email' => 'ola@example.com'])->assertCreated()->json('data.id');
    $this->postJson("{$base}/campaigns/{$s['campaign']}/participants", ['creator_id' => $newcomer, 'fee' => 30000])->assertCreated();
    $this->postJson("{$base}/campaigns/{$s['campaign']}/participants", ['creator_id' => $newcomer])->assertStatus(409);

    $invitation = Invitation::query()->where('email', 'ola@example.com')->sole();
    expect($invitation->role->key)->toBe('creator');
    $this->getJson("/api/v1/workspaces/{$s['ws']->id}/billing")->assertOk()
        ->assertJsonPath('data.entitlements.0', ['key' => 'seats', 'label' => 'Team members', 'limit' => 5, 'used' => 1]);

    // A creator who is already a member is told directly.
    $this->postJson("{$base}/campaigns/{$s['campaign']}/participants", ['creator_id' => $s['creator']])->assertCreated();
    Notification::assertSentTo($s['creatorUser'], UgcNotification::class);
});

it('shows a creator only their own campaigns, without budgets or other creators', function (): void {
    $s = ugcSetup($this);
    ugcJoin($this, $s);
    $other = $this->actingAs($s['owner'])->postJson("{$s['base']}/creators", ['name' => 'Ola Frame', 'email' => 'ola@example.com'])->json('data.id');
    $this->postJson("{$s['base']}/campaigns/{$s['campaign']}/participants", ['creator_id' => $other, 'fee' => 1])->assertCreated();
    $this->postJson("{$s['base']}/campaigns", ugcBrief($s['brand'], ['name' => 'Secret draft']))->assertCreated();

    $mine = $this->actingAs($s['creatorUser'])->getJson("{$s['base']}/my/campaigns")->assertOk()->json('data');
    expect($mine)->toHaveCount(1)
        ->and($mine[0]['campaign'])->not->toHaveKey('budget')
        ->and($mine[0]['participation'])->toMatchArray(['status' => 'accepted', 'fee' => 50000])
        ->and($mine[0]['participation']['creator'])->not->toHaveKey('email');

    $this->getJson("{$s['base']}/campaigns")->assertForbidden();
    $this->getJson("{$s['base']}/creators")->assertForbidden();
    $this->getJson("/api/v1/workspaces/{$s['ws']->id}/brands")->assertForbidden();
    $this->getJson("/api/v1/workspaces/{$s['ws']->id}/media")->assertForbidden();
});

it('takes submissions only from accepted creators, with honest classification', function (): void {
    $s = ugcSetup($this);
    $this->postJson("{$s['base']}/campaigns/{$s['campaign']}/participants", ['creator_id' => $s['creator'], 'fee' => 50000])->assertCreated();
    $this->actingAs($s['creatorUser'])->postJson("{$s['base']}/my/campaigns/{$s['campaign']}/uploads", ['filename' => 'a.png', 'content_type' => 'image/png', 'size_bytes' => 10])
        ->assertStatus(409)->assertJsonPath('error.code', 'ugc.not_participating');
    $this->postJson("{$s['base']}/my/campaigns/{$s['campaign']}/respond", ['accept' => true])->assertOk();

    $file = ugcUpload($this, $s, pngBytes(), $s['campaign']);
    $submit = fn (array $data) => $this->postJson("{$s['base']}/my/campaigns/{$s['campaign']}/deliverables", ['title' => 'Morning pour', 'media_asset_id' => $file] + $data);

    $submit(['content_class' => 'authentic'])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => ['disclosure']]]]);
    $submit(['content_class' => 'authentic', 'disclosure' => '#ad', 'is_testimonial' => true])->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => ['substantiation']]]]);
    $submit(['content_class' => 'made-up', 'disclosure' => '#ad'])->assertStatus(422);
    $d = $submit(['content_class' => 'authentic', 'disclosure' => '#ad', 'note' => 'First take'])->assertCreated()->json('data');

    expect($d)->toMatchArray(['status' => 'submitted', 'content_class' => 'authentic', 'disclosure' => '#ad'])
        ->and($d['current_revision'])->toMatchArray(['number' => 1, 'note' => 'First take'])
        ->and($d['current_revision']['file']['status'])->toBe('ready');
    // The upload stays out of the brand's content library.
    $this->actingAs($s['owner'])->getJson("/api/v1/workspaces/{$s['ws']->id}/media")->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/workspaces/{$s['ws']->id}/media/{$file}")->assertNotFound();
});

it('reviews with comments and revisions, keeping every version', function (): void {
    $s = ugcSetup($this);
    ugcJoin($this, $s);
    $first = ugcUpload($this, $s, pngBytes(), $s['campaign']);
    $id = $this->postJson("{$s['base']}/my/campaigns/{$s['campaign']}/deliverables", ['title' => 'Pour', 'media_asset_id' => $first, 'content_class' => 'authentic', 'disclosure' => '#ad'])->json('data.id');

    $this->actingAs($s['owner'])->postJson("{$s['base']}/deliverables/{$id}/comments", ['body' => 'Lovely light here', 'at_seconds' => 3])->assertCreated();
    $this->postJson("{$s['base']}/deliverables/{$id}/request-changes", ['message' => 'Show the label, please'])->assertOk()->assertJsonPath('data.status', 'changes_requested');
    Notification::assertSentTo($s['creatorUser'], UgcNotification::class);

    $second = ugcUpload($this->actingAs($s['creatorUser']), $s, pngBytes(80, 60), $s['campaign']);
    $detail = $this->postJson("{$s['base']}/deliverables/{$id}/revisions", ['media_asset_id' => $second, 'note' => 'Label in frame'])->assertOk()->json('data');

    expect($detail['status'])->toBe('submitted')
        ->and(collect($detail['revisions'])->pluck('number')->all())->toBe([1, 2])
        ->and(collect($detail['comments'])->pluck('body')->all())->toBe(['Lovely light here', 'Show the label, please'])
        ->and($detail['comments'][0]['at_seconds'])->toBe(3)
        ->and(UgcRevision::query()->where('deliverable_id', $id)->pluck('submitted_by')->unique()->all())->toBe([$s['creatorUser']->id]);
    $this->postJson("{$s['base']}/deliverables/{$id}/revisions", ['media_asset_id' => $second])->assertStatus(409);
});

it('approves only with a current licence the creator accepted, consent for synthetic content and proof for testimonials', function (): void {
    $s = ugcSetup($this);
    ugcJoin($this, $s);
    $file = ugcUpload($this, $s, pngBytes(), $s['campaign']);
    $id = $this->postJson("{$s['base']}/my/campaigns/{$s['campaign']}/deliverables", ['title' => 'Avatar spot', 'media_asset_id' => $file, 'content_class' => 'synthetic', 'disclosure' => 'Made with AI'])->json('data.id');

    $this->actingAs($s['owner'])->getJson("{$s['base']}/deliverables/{$id}")->assertJsonCount(2, 'data.approval_problems');
    $this->postJson("{$s['base']}/deliverables/{$id}/approve")->assertStatus(422)->assertJsonPath('error.code', 'ugc.cannot_approve');

    $grant = ugcLicence($this, $s);
    $accepted = UgcRightsGrant::query()->findOrFail($grant);
    expect($accepted->status)->toBe('active')
        ->and($accepted->accepted_by)->toBe($s['creatorUser']->id)
        ->and($accepted->acceptance_evidence)->toHaveKeys(['method', 'terms_sha256', 'ip_hash', 'user_agent_hash']);

    $this->actingAs($s['owner'])->postJson("{$s['base']}/deliverables/{$id}/approve")->assertStatus(422)
        ->assertJsonPath('error.details.problems', ['Synthetic content needs a recorded likeness and voice consent.']);
    $this->postJson("{$s['base']}/campaigns/{$s['campaign']}/releases", ['creator_id' => $s['creator'], 'kind' => 'likeness_voice', 'subject' => 'Maya Lens'])->assertCreated();
    $this->postJson("{$s['base']}/deliverables/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    expect(collect($this->getJson("/api/v1/workspaces/{$s['ws']->id}/audit-events")->json('data'))->pluck('action'))
        ->toContain('ugc.rights_accepted', 'ugc.release_recorded', 'ugc.deliverable_approved');
});

it('records an agreement signed elsewhere only with the signed file, which creators never see', function (): void {
    $s = ugcSetup($this);
    ugcJoin($this, $s);
    $this->actingAs($s['owner']);
    $terms = ['creator_id' => $s['creator'], 'channels' => ['test_network'], 'territories' => ['US'], 'starts_on' => now()->toDateString(), 'ends_on' => now()->addMonths(6)->toDateString(), 'signed_outside' => true];
    $this->postJson("{$s['base']}/campaigns/{$s['campaign']}/licences", $terms)->assertStatus(422);

    $pdf = ugcUpload($this, $s, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n", null, 'agreement.pdf', 'application/pdf');
    $grant = $this->postJson("{$s['base']}/campaigns/{$s['campaign']}/licences", $terms + ['evidence_asset_id' => $pdf])->assertCreated()->json('data');
    expect($grant)->toMatchArray(['status' => 'active', 'acceptance_method' => 'signed_document'])
        ->and($grant['evidence']['mime_type'])->toBe('application/pdf');

    $this->actingAs($s['creatorUser'])->getJson("{$s['base']}/files/{$pdf}")->assertNotFound();
    expect($this->getJson("{$s['base']}/my/campaigns/{$s['campaign']}")->json('data.participation.licences.0.evidence'))->toBeNull();
});

it('lets licensed creator content into the library and enforces the licence when publishing', function (): void {
    $s = ugcSetup($this);
    ugcJoin($this, $s);
    ugcLicence($this, $s);
    $file = ugcUpload($this, $s, pngBytes(), $s['campaign']);
    $id = $this->postJson("{$s['base']}/my/campaigns/{$s['campaign']}/deliverables", ['title' => 'Pour', 'media_asset_id' => $file, 'content_class' => 'authentic', 'disclosure' => '#ad'])->json('data.id');
    $this->actingAs($s['owner'])->postJson("{$s['base']}/deliverables/{$id}/add-to-library")->assertStatus(409);
    $this->postJson("{$s['base']}/deliverables/{$id}/approve")->assertOk();
    $this->postJson("{$s['base']}/deliverables/{$id}/add-to-library")->assertOk()->assertJsonPath('data.in_library', true);

    $asset = MediaAsset::query()->findOrFail($file);
    expect($asset)->toMatchArray(['origin' => 'library', 'rights_status' => 'licensed', 'disclosure' => '#ad', 'content_class' => 'authentic']);

    connectTestNetwork($this, $s['owner'], $s['ws'], 'full', $s['brand']);
    $account = SocialAccount::query()->where('workspace_id', $s['ws']->id)->where('display_name', 'Test Business Page')->value('id');
    $post = fn (string $text) => $this->postJson("/api/v1/workspaces/{$s['ws']->id}/content", ['brand_id' => $s['brand'], 'title' => 'UGC post', 'text' => $text, 'media_asset_ids' => [$file], 'destinations' => [['social_account_id' => $account]]])->assertCreated()->json('data');
    $issues = fn (array $content) => collect($content['current_version']['destinations'][0]['issues'])->pluck('code')->all();

    expect($issues($post('Cold brew mornings')))->toContain('ugc.disclosure_missing')
        ->and($issues($post('Cold brew mornings #ad')))->not->toContain('ugc.disclosure_missing', 'ugc.rights_channel', 'ugc.rights_expired');

    UgcRightsGrant::query()->update(['ends_on' => now()->subDay()->toDateString()]);
    expect($issues($post('Cold brew mornings #ad')))->toContain('ugc.rights_expired');
    UgcRightsGrant::query()->update(['ends_on' => now()->addYear()->toDateString(), 'channels' => ['instagram']]);
    expect($issues($post('Cold brew mornings #ad')))->toContain('ugc.rights_channel');
});

it('marks creator payments settled only with a reference or proof', function (): void {
    $s = ugcSetup($this);
    ugcJoin($this, $s);
    $this->actingAs($s['owner']);
    $m = $this->postJson("{$s['base']}/campaigns/{$s['campaign']}/milestones", ['creator_id' => $s['creator'], 'label' => 'On approval', 'amount' => 50000])->assertCreated()->json('data');
    expect($m)->toMatchArray(['status' => 'planned', 'currency' => 'USD']);

    $this->patchJson("{$s['base']}/milestones/{$m['id']}", ['status' => 'paid_external'])->assertStatus(422);
    $this->patchJson("{$s['base']}/milestones/{$m['id']}", ['status' => 'paid_external', 'payment_reference' => 'BANK-2291'])->assertOk()
        ->assertJsonPath('data.status', 'paid_external')->assertJsonPath('data.payment_reference', 'BANK-2291');
    $this->patchJson("{$s['base']}/milestones/{$m['id']}", ['status' => 'cancelled'])->assertStatus(409);
    // Creators see their milestones, not the brand's payment references.
    expect($this->actingAs($s['creatorUser'])->getJson("{$s['base']}/my/campaigns/{$s['campaign']}")->json('data.participation.milestones.0'))
        ->toMatchArray(['status' => 'paid_external', 'payment_reference' => null]);
});

it('warns the brand team before licences end', function (): void {
    $s = ugcSetup($this);
    ugcJoin($this, $s);
    ugcLicence($this, $s, ['ends_on' => now()->addDays(10)->toDateString()]);
    $this->artisan('ugc:rights-check')->assertSuccessful();
    $this->artisan('ugc:rights-check')->assertSuccessful();

    Notification::assertSentToTimes($s['owner'], UgcNotification::class, 3); // two creator updates aside, one expiry warning
    expect(UgcRightsGrant::query()->sole()->expiry_notified_at)->not->toBeNull();
});

it('keeps creators to their own submissions', function (): void {
    $s = ugcSetup($this);
    ugcJoin($this, $s);
    $file = ugcUpload($this, $s, pngBytes(), $s['campaign']);
    $id = $this->postJson("{$s['base']}/my/campaigns/{$s['campaign']}/deliverables", ['title' => 'Pour', 'media_asset_id' => $file, 'content_class' => 'authentic', 'disclosure' => '#ad'])->json('data.id');

    $other = addMember($s['ws'], ['creator']);
    $this->actingAs($other)->getJson("{$s['base']}/deliverables/{$id}")->assertNotFound();
    $this->getJson("{$s['base']}/files/{$file}")->assertNotFound();
    $this->getJson("{$s['base']}/campaigns/{$s['campaign']}/deliverables")->assertNotFound();
    $this->actingAs($s['creatorUser'])->postJson("{$s['base']}/deliverables/{$id}/approve")->assertForbidden();
});

it('accepts video from creators but keeps the library to images', function (): void {
    $s = ugcSetup($this);
    ugcJoin($this, $s);
    $mp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\x00", 64);
    $video = ugcUpload($this, $s, $mp4, $s['campaign'], 'clip.mp4', 'video/mp4');
    expect(MediaAsset::query()->findOrFail($video))->toMatchArray(['status' => 'ready', 'mime_type' => 'video/mp4']);

    $library = readyMedia($this, $s['ws'], $mp4, 'video/mp4');
    expect(MediaAsset::query()->findOrFail($library)->status)->toBe('rejected');
});

it('flags testimonial-style claims in AI drafts', function (): void {
    $out = app(OutputChecker::class)->check("I lost 5 kg in a week with this!\n---\nCold brew in seconds.", 2, [], null, [], false);
    expect(collect($out[0]['issues'])->pluck('code'))->toContain('testimonial_claim')
        ->and($out[1]['issues'])->toBe([]);
});
