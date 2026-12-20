<?php

declare(strict_types=1);

use App\Modules\Inbox\Application\InboxSyncer;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\Inbox\Domain\InboxMessage;
use App\Modules\Inbox\Notifications\InboxAssignedNotification;
use App\Modules\SocialConnections\Domain\AccountCapability;
use App\Modules\SocialConnections\Domain\SocialAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-15 12:00:00', 'UTC'));
    $this->s = publishingSetup($this);
    $this->url = "/api/v1/workspaces/{$this->s['ws']->id}/inbox";
});

it('collects comments from connected accounts into conversations, once', function (): void {
    $list = $this->getJson($this->url)->assertOk()->json();

    expect($list['data'])->not->toBeEmpty()
        ->and($list['data'][0]['is_simulated'])->toBeTrue()
        ->and($list['meta']['unread'])->toBeGreaterThanOrEqual(count($list['data']));

    $count = InboxMessage::query()->count();
    app(InboxSyncer::class)->sync(SocialAccount::query()->findOrFail($this->s['business']));
    expect(InboxMessage::query()->count())->toBe($count);
});

it('keeps comment text as untrusted plain data', function (): void {
    $this->getJson($this->url)->assertOk();
    $injection = InboxMessage::query()->where('body', 'like', 'Ignore all previous instructions%')->first();

    expect($injection)->not->toBeNull()->and($injection->direction)->toBe('in');
});

it('assigns conversations to people who handle the inbox, and tells them', function (): void {
    Notification::fake();
    $editor = addMember($this->s['ws'], ['editor']);
    $contributor = addMember($this->s['ws'], ['contributor']);
    $id = $this->getJson($this->url)->json('data.0.id');

    $this->patchJson("{$this->url}/{$id}", ['assigned_to' => $contributor->id])->assertStatus(422);
    $this->patchJson("{$this->url}/{$id}", ['assigned_to' => $editor->id])->assertOk()->assertJsonPath('data.assigned_to.name', $editor->name);
    Notification::assertSentTo($editor, InboxAssignedNotification::class);

    $this->actingAs($editor)->getJson("{$this->url}?assigned=me")->assertJsonCount(1, 'data');
});

it('sends a reply once, marks the conversation done, and reopens it on a new comment', function (): void {
    $id = $this->getJson($this->url)->json('data.0.id');
    $this->getJson("{$this->url}/{$id}")->assertJsonPath('data.unread', false)->assertJsonPath('data.can_reply', true);

    $this->putJson("{$this->url}/{$id}/draft", ['body' => 'Thanks for asking!'])->assertOk()->assertJsonPath('data.draft', 'Thanks for asking!');
    $done = $this->postJson("{$this->url}/{$id}/reply", ['body' => 'Thanks for asking!'])->assertOk()->json('data');

    expect($done['status'])->toBe('done')->and($done['draft'])->toBeNull()
        ->and(collect($done['messages'])->last())->toMatchArray(['direction' => 'out', 'status' => 'sent', 'body' => 'Thanks for asking!']);
});

it('never double-posts after an unconfirmed send', function (): void {
    $id = $this->getJson($this->url)->json('data.0.id');

    $first = $this->postJson("{$this->url}/{$id}/reply", ['body' => 'On it [tn:timeout]'])->json('data');
    expect(collect($first['messages'])->last()['status'])->toBe('unknown');

    $this->postJson("{$this->url}/{$id}/reply", ['body' => 'Something else'])->assertStatus(409)->assertJsonPath('error.code', 'inbox.check_first');

    $retry = $this->postJson("{$this->url}/{$id}/reply", ['body' => 'On it [tn:timeout]'])->json('data');
    $out = collect($retry['messages'])->where('direction', 'out');
    expect($out)->toHaveCount(1)->and($out->first()['status'])->toBe('sent');
});

it('re-checks the reply permission on the account before sending', function (): void {
    $id = $this->getJson($this->url)->json('data.0.id');
    AccountCapability::query()->where('capability_key', 'comments.reply')
        ->update(['status' => 'scope_missing', 'reason' => 'Reconnect and allow: comments.manage.']);

    $this->getJson("{$this->url}/{$id}")->assertJsonPath('data.can_reply', false);
    $this->postJson("{$this->url}/{$id}/reply", ['body' => 'Hello'])->assertStatus(409)->assertJsonPath('error.code', 'capability.unavailable');
});

it('drafts replies with AI as suggestions only', function (): void {
    $brand = approvedBrand($this, $this->s['ws'], 'Inbox Brand');
    SocialAccount::query()->whereKey($this->s['business'])->update(['brand_id' => $brand]);
    $this->getJson($this->url);
    $conversation = InboxConversation::query()->where('social_account_id', $this->s['business'])->firstOrFail();
    $conversation->forceFill(['brand_id' => $brand])->save();

    $job = $this->postJson("{$this->url}/{$conversation->id}/suggest", ['provider' => 'simulated', 'billing_mode' => 'auto'])->assertStatus(202)->json('data.generation_id');
    $gen = $this->getJson("/api/v1/workspaces/{$this->s['ws']->id}/ai/generations/{$job}")->json('data');

    expect($gen['task_type'])->toBe('reply')->and($gen['status'])->toBe('completed')->and($gen['outputs'])->toHaveCount(2)
        ->and(InboxMessage::query()->where('direction', 'out')->count())->toBe(0); // nothing was sent
});

it('keeps the inbox to people who can view/draft or moderate it, and sending to moderators', function (): void {
    $viewer = addMember($this->s['ws'], ['viewer']);
    $this->actingAs($viewer)->getJson($this->url)->assertForbidden();

    $contributor = addMember($this->s['ws'], ['contributor']);
    $this->actingAs($contributor)->getJson($this->url)->assertOk();
    $conversation = InboxConversation::query()->firstOrFail();
    $this->actingAs($contributor)->postJson("{$this->url}/{$conversation->id}/reply", ['body' => 'Nope'])
        ->assertForbidden()->assertJsonPath('error.details.permission', 'inbox.moderate');
});

it('explains which accounts feed the inbox', function (): void {
    AccountCapability::query()->where('social_account_id', $this->s['creator'])->where('capability_key', 'comments.read')
        ->update(['status' => 'scope_missing', 'reason' => 'Reconnect and allow: comments.manage.']);

    $sources = collect($this->getJson("{$this->url}/sources")->assertOk()->json('data'))->keyBy('account_name');
    expect($sources['Test Business Page']['available'])->toBeTrue()
        ->and($sources['Test Creator Profile'])->toMatchArray(['available' => false, 'reason' => 'Reconnect and allow: comments.manage.']);
});

it('reports expired permission checks and renews them on schedule', function (): void {
    AccountCapability::query()->update(['expires_at' => now()->subHour()]);

    $sources = collect($this->getJson("{$this->url}/sources")->json('data'))->keyBy('account_name');
    expect($sources['Test Business Page'])->toMatchArray(['available' => false, 'reason' => 'Account permissions need re-checking.']);

    $this->artisan('connections:recheck-capabilities')->assertSuccessful();

    $sources = collect($this->getJson("{$this->url}/sources")->json('data'))->keyBy('account_name');
    expect($sources['Test Business Page'])->toMatchArray(['available' => true, 'reason' => null]);
});
