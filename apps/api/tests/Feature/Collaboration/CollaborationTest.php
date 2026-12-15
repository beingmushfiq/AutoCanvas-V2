<?php

declare(strict_types=1);

use App\Modules\Collaboration\Notifications\MentionNotification;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Notifications\ContentReviewNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->s = publishingSetup($this, selfApproval: false);
    $this->base = "/api/v1/workspaces/{$this->s['ws']->id}";
    $this->item = draftContent($this, $this->s);
    $this->comments = "{$this->base}/content/{$this->item['id']}/comments";
});

it('threads comments on content and notifies the people mentioned', function (): void {
    Notification::fake();
    $editor = addMember($this->s['ws'], ['editor']);

    $comment = $this->postJson($this->comments, ['body' => 'Can you check the price?', 'mention_ids' => [$editor->id]])
        ->assertCreated()->json('data');

    expect($comment['mentions'])->toBe([['id' => $editor->id, 'name' => $editor->name]])
        ->and($comment['version_number'])->toBe(1);
    Notification::assertSentTo($editor, MentionNotification::class);
    Notification::assertNotSentTo($this->s['owner'], MentionNotification::class);
    $this->getJson($this->comments)->assertJsonCount(1, 'data');
});

it('only mentions members who can see the content', function (): void {
    [$stranger] = orgOwner(name: 'Elsewhere');
    $this->postJson($this->comments, ['body' => 'Hi', 'mention_ids' => [$stranger->id]])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => ['mention_ids']]]]);
});

it('lets authors and editors resolve, and only authors delete', function (): void {
    $contributor = addMember($this->s['ws'], ['contributor']);
    $viewer = addMember($this->s['ws'], ['viewer']);
    $id = $this->postJson($this->comments, ['body' => 'Looks good'])->json('data.id');

    $this->actingAs($viewer)->patchJson("{$this->comments}/{$id}", ['resolved' => true])->assertForbidden();
    $this->actingAs($contributor)->patchJson("{$this->comments}/{$id}", ['resolved' => true])->assertOk()->assertJsonPath('data.resolved', true);
    $this->actingAs($contributor)->deleteJson("{$this->comments}/{$id}")->assertForbidden();
    $this->actingAs($this->s['owner'])->deleteJson("{$this->comments}/{$id}")->assertNoContent();
});

it('does not reach comments through another post', function (): void {
    $id = $this->postJson($this->comments, ['body' => 'On the first post'])->json('data.id');
    $other = draftContent($this, $this->s, ['title' => 'Other']);

    $this->patchJson("{$this->base}/content/{$other['id']}/comments/{$id}", ['resolved' => true])->assertNotFound();
});

it('asks a named reviewer, and only them', function (): void {
    Notification::fake();
    $alice = addMember($this->s['ws'], ['editor']);
    $bob = addMember($this->s['ws'], ['editor']);

    $this->postJson("{$this->base}/content/{$this->item['id']}/submit-review", ['version_id' => $this->item['current_version']['id'], 'reviewer_id' => $alice->id])
        ->assertOk()->assertJsonPath('data.approvals.0.assigned_to', $alice->name);

    Notification::assertSentTo($alice, ContentReviewNotification::class);
    Notification::assertNotSentTo($bob, ContentReviewNotification::class);
});

it('refuses reviewers who can\'t approve', function (): void {
    $contributor = addMember($this->s['ws'], ['contributor']);
    $this->postJson("{$this->base}/content/{$this->item['id']}/submit-review", ['version_id' => $this->item['current_version']['id'], 'reviewer_id' => $contributor->id])
        ->assertStatus(422);
});

it('respects notification preferences for in-app and email', function (): void {
    $editor = addMember($this->s['ws'], ['editor']);
    $this->actingAs($editor)->putJson('/api/v1/me/notification-preferences', ['preferences' => [
        ['type' => 'content.mentioned', 'in_app' => true, 'email' => false],
    ]])->assertOk();

    $channels = (new MentionNotification(ContentItem::query()->findOrFail($this->item['id']), 'Someone', 'Hi'))->via($editor);
    expect($channels)->toBe(['database']);

    $prefs = collect($this->getJson('/api/v1/me/notification-preferences')->json('data'))->keyBy('type');
    expect($prefs['content.mentioned'])->toMatchArray(['in_app' => true, 'email' => false])
        ->and($prefs['content.review_requested'])->toMatchArray(['in_app' => true, 'email' => true]);
});

it('emails people when they are mentioned, by default', function (): void {
    $editor = addMember($this->s['ws'], ['editor']);
    $mail = (new MentionNotification(ContentItem::query()->findOrFail($this->item['id']), 'Sam', 'Check this'))->toMail($editor);

    expect($mail->subject)->toContain('Sam mentioned you')->and($mail->actionUrl)->toContain('/content/');
});
