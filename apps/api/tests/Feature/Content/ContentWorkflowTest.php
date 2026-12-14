<?php

declare(strict_types=1);

use App\Modules\Content\Domain\ContentApproval;
use App\Modules\Content\Domain\ContentVersion;
use App\Modules\Content\Notifications\ContentReviewNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->s = publishingSetup($this);
    $this->base = "/api/v1/workspaces/{$this->s['ws']->id}/content";
});

it('creates a draft as version 1 with per-account validation', function (): void {
    $item = draftContent($this, $this->s);

    expect($item['status'])->toBe('draft')
        ->and($item['current_version']['version_number'])->toBe(1)
        ->and($item['current_version']['destinations'][0]['account_name'])->toBe('Test Business Page')
        ->and($item['current_version']['destinations'][0]['issues'])->toBe([])
        ->and($item['permissions']['approve'])->toBeTrue();
});

it('explains what blocks each destination', function (): void {
    // An account of another brand, text over the network limit, and an image with unknown rights.
    $otherBrand = createBrand($this, $this->s['ws'], 'Other')['id'];
    $this->patchJson("/api/v1/workspaces/{$this->s['ws']->id}/social-accounts/{$this->s['creator']}", ['brand_id' => $otherBrand])->assertOk();
    $image = readyMedia($this, $this->s['ws'], pngBytes(), 'image/png', rights: 'unknown');

    $item = draftContent($this, $this->s, [
        'text' => str_repeat('a', 501),
        'media_asset_ids' => [$image],
        'destinations' => [['social_account_id' => $this->s['business']], ['social_account_id' => $this->s['creator']]],
    ]);
    $codes = collect($item['current_version']['destinations'])->mapWithKeys(fn ($d) => [$d['account_name'] => collect($d['issues'])->pluck('code')->all()]);

    expect($codes['Test Business Page'])->toContain('content.too_long', 'media.rights_unknown')
        ->and($codes['Test Creator Profile'])->toContain('destination.wrong_brand');
    $this->postJson("{$this->base}/{$item['id']}/submit-review", ['version_id' => $item['current_version']['id']])
        ->assertStatus(422)->assertJsonPath('error.code', 'content.invalid');
});

it('refuses accounts and media from other workspaces', function (): void {
    $other = publishingSetup($this);
    $this->actingAs($this->s['owner']);

    $this->postJson($this->base, ['brand_id' => $this->s['brand'], 'title' => 'x', 'destinations' => [['social_account_id' => $other['business']]]])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => ['destinations']]]]);
    $this->postJson($this->base, ['brand_id' => $other['brand'], 'title' => 'x'])->assertStatus(422);
});

it('saves immutable versions with conflict detection', function (): void {
    $item = draftContent($this, $this->s);
    $v1 = $item['current_version']['id'];

    $v2 = $this->postJson("{$this->base}/{$item['id']}/versions", ['base_version_id' => $v1, 'text' => 'Updated'])->assertCreated()->json('data');
    expect($v2['current_version']['version_number'])->toBe(2)->and($v2['current_version']['text'])->toBe('Updated');

    $this->postJson("{$this->base}/{$item['id']}/versions", ['base_version_id' => $v1, 'text' => 'Stale'])
        ->assertStatus(409)->assertJsonPath('error.code', 'content.version_conflict');
    expect(fn () => ContentVersion::query()->findOrFail($v1)->update(['checksum' => 'x']))->toThrow(LogicException::class);
});

it('runs review: submit notifies approvers, approval binds to the version, edits reopen it', function (): void {
    Notification::fake();
    $editor = addMember($this->s['ws'], ['editor']);
    $this->actingAs($editor);
    $item = draftContent($this, $this->s);

    $this->postJson("{$this->base}/{$item['id']}/submit-review", ['version_id' => $item['current_version']['id']])
        ->assertOk()->assertJsonPath('data.status', 'in_review');
    Notification::assertSentTo($this->s['owner'], ContentReviewNotification::class, fn ($n) => $n->databaseType($this->s['owner']) === 'content.review_requested');

    $this->actingAs($this->s['owner'])->postJson("{$this->base}/{$item['id']}/approve", ['version_id' => $item['current_version']['id']])
        ->assertOk()->assertJsonPath('data.status', 'approved');

    // Any edit after approval returns to draft and invalidates the approval.
    $this->actingAs($editor)->postJson("{$this->base}/{$item['id']}/versions", ['base_version_id' => $item['current_version']['id'], 'text' => 'Changed'])
        ->assertCreated()->assertJsonPath('data.status', 'draft');
    expect(ContentApproval::query()->pluck('status')->all())->toBe(['invalidated']);
});

it('stops authors approving their own content unless the workspace allows it', function (): void {
    $this->s['ws']->update(['allow_self_approval' => false]);
    $item = draftContent($this, $this->s);

    $this->postJson("{$this->base}/{$item['id']}/approve", ['version_id' => $item['current_version']['id']])
        ->assertForbidden()->assertJsonPath('error.code', 'content.self_approval_forbidden');
    expect($this->getJson("{$this->base}/{$item['id']}")->json('data.permissions.approve'))->toBeFalse();
});

it('requests changes with a comment and tells the author', function (): void {
    Notification::fake();
    $editor = addMember($this->s['ws'], ['editor']);
    $item = draftContent($this->actingAs($editor), $this->s);
    $this->postJson("{$this->base}/{$item['id']}/submit-review", ['version_id' => $item['current_version']['id']])->assertOk();

    $this->actingAs($this->s['owner'])->postJson("{$this->base}/{$item['id']}/request-changes", ['version_id' => $item['current_version']['id']])->assertStatus(422);
    $this->postJson("{$this->base}/{$item['id']}/request-changes", ['version_id' => $item['current_version']['id'], 'comment' => 'Mention the price.'])
        ->assertOk()->assertJsonPath('data.status', 'changes_requested')->assertJsonPath('data.approvals.0.comment', 'Mention the price.');
    Notification::assertSentTo($editor, ContentReviewNotification::class);
});

it('enforces content permissions', function (): void {
    $viewer = addMember($this->s['ws'], ['viewer']);
    $contributor = addMember($this->s['ws'], ['contributor']);
    $item = draftContent($this, $this->s);

    $this->actingAs($viewer)->getJson("{$this->base}/{$item['id']}")->assertOk();
    $this->actingAs($viewer)->postJson($this->base, ['brand_id' => $this->s['brand'], 'title' => 'x'])->assertForbidden();
    $this->actingAs($contributor)->postJson("{$this->base}/{$item['id']}/approve", ['version_id' => $item['current_version']['id']])
        ->assertForbidden()->assertJsonPath('error.details.permission', 'content.approve');
});
