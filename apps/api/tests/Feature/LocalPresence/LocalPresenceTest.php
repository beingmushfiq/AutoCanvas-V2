<?php

declare(strict_types=1);

use App\Modules\LocalPresence\Application\LocalPresence;
use App\Modules\LocalPresence\Domain\GbpConnection;
use App\Modules\LocalPresence\Domain\GbpLocation;
use App\Modules\LocalPresence\Domain\GbpReply;
use App\Modules\LocalPresence\Domain\GbpReview;
use App\Modules\LocalPresence\Notifications\ReviewsNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    Http::preventStrayRequests(); // nothing here may ever call Google
    $this->s = gbpSetup($this);
});

it('stays hidden when the feature is off', function (): void {
    config(['features.gbp' => false]);
    $this->getJson($this->s['base'])->assertNotFound();
});

it('keeps Google behind the policy gate and shows what is unavailable', function (): void {
    $o = $this->getJson($this->s['base'])->assertOk()->json('data');
    expect($o['policy']['gate'])->toBe('unresolved')->and($o['policy']['providers'])->toBe(['fixture'])
        ->and($o['connection']['fixture'])->toBeTrue()->and($o['connection']['attestation'])->toContain('authorized');
    $caps = collect($o['capabilities'])->keyBy('key');
    expect($caps['gbp.reviews.reply']['available'])->toBeTrue()
        ->and($caps['gbp.posts.create']['available'])->toBeFalse()->and($caps['gbp.posts.create']['reason'])->toContain('policy')
        ->and($caps['gbp.notifications.subscribe']['available'])->toBeFalse();

    // Google can't be connected, even with the gate set to cleared: there is no adapter yet.
    [$other, $ws2] = orgOwner(name: 'Other');
    $this->actingAs($other);
    foreach (['unresolved', 'cleared'] as $gate) {
        config(['gbp.policy_gate' => $gate]);
        $this->postJson("/api/v1/workspaces/{$ws2->id}/local-presence/connections", ['provider' => 'google', 'attestation' => true])
            ->assertConflict()->assertJsonPath('error.code', 'gbp.policy_gate');
    }
    $this->postJson("/api/v1/workspaces/{$ws2->id}/local-presence/connections", ['provider' => 'fixture'])->assertUnprocessable();
});

it('discovers locations and reads reviews only for verified, managed ones', function (): void {
    $o = $this->getJson($this->s['base'])->assertOk()->json('data');
    $kiosk = collect($o['locations'])->firstWhere('id', $this->s['kiosk']);
    expect($o['locations'])->toHaveCount(3)->and($kiosk['verified'])->toBeFalse()->and($kiosk['reviews'])->toBeNull()
        ->and($o['summary']['count'])->toBe(5)->and($o['summary']['by_rating']['5'])->toBe(1)->and($o['summary']['replied'])->toBe(1);

    $this->patchJson("{$this->s['base']}/locations/{$this->s['kiosk']}", ['managed' => true])->assertOk();
    expect(GbpReview::query()->where('location_id', $this->s['kiosk'])->count())->toBe(0); // unverified: nothing fetched

    $reviews = $this->getJson("{$this->s['base']}/reviews?unanswered=1")->assertOk()->json('data');
    expect($reviews)->toHaveCount(4)->and(collect($reviews)->pluck('comment'))->not->toContain('Hidden: this location is not verified.');
    expect($this->getJson("{$this->s['base']}/reviews?rating=1")->json('data'))->toHaveCount(1);

    // Unmanaging a location drops its review content.
    $this->patchJson("{$this->s['base']}/locations/{$this->s['oldTown']}", ['managed' => false])->assertOk();
    expect(GbpReview::query()->where('location_id', $this->s['oldTown'])->count())->toBe(0);
});

it('sends a reply only after approval and explicit consent, then records moderation', function (): void {
    $review = gbpReview($this, $this->s, 'Waited twenty minutes for a coffee on Saturday.');
    $draft = $this->postJson("{$this->s['base']}/reviews/{$review['id']}/drafts", ['text' => 'Sorry for the wait. We\'ll give you a free coffee if you update your review.'])->assertOk()->json('data');
    expect(collect($draft['checks'])->pluck('code')->all())->toContain('incentive', 'review_change');
    $this->postJson("{$this->s['base']}/replies/{$draft['id']}/send", ['consent' => true])->assertConflict(); // not approved
    $this->postJson("{$this->s['base']}/replies/{$draft['id']}/approve")->assertUnprocessable()->assertJsonPath('error.code', 'gbp.reply_blocked');

    $draft = $this->postJson("{$this->s['base']}/reviews/{$review['id']}/drafts", ['text' => 'Sorry for the wait on Saturday. Please talk to us next time you visit.'])->assertOk()->json('data');
    $this->postJson("{$this->s['base']}/replies/{$draft['id']}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("{$this->s['base']}/replies/{$draft['id']}/send", [])->assertUnprocessable(); // consent required
    $sent = $this->postJson("{$this->s['base']}/replies/{$draft['id']}/send", ['consent' => true])->assertOk()->json('data');
    expect($sent['status'])->toBe('submitted')->and($sent['moderation_state'])->toBe('APPROVED')->and($sent['consent_by'])->toBe($this->s['owner']->name);

    $detail = $this->getJson("{$this->s['base']}/reviews/{$review['id']}")->assertOk()->json('data');
    expect($detail['provider_reply']['state'])->toBe('APPROVED')->and($detail['draft'])->toBeNull()
        ->and(collect($detail['events'])->pluck('type')->all())->toContain('reply_drafted', 'reply_approved', 'reply_submitted', 'moderation_updated');

    $this->deleteJson("{$this->s['base']}/reviews/{$review['id']}/reply")->assertNoContent();
    expect($this->getJson("{$this->s['base']}/reviews/{$review['id']}")->json('data.provider_reply'))->toBeNull();
});

it('records a rejected reply and tells the sender', function (): void {
    $review = gbpReview($this, $this->s, 'Closed when the sign said open.');
    $reply = GbpReply::query()->create(['workspace_id' => $this->s['ws']->id, 'location_id' => $this->s['oldTown'], 'review_id' => $review['id'], 'provider_review_id' => GbpReview::query()->findOrFail($review['id'])->provider_review_id,
        'text' => 'See www.example.com for our hours.', 'checks' => [], 'status' => 'approved', 'approved_by' => $this->s['owner']->id, 'approved_at' => now()]);
    $this->postJson("{$this->s['base']}/replies/{$reply->id}/send", ['consent' => true])->assertOk()
        ->assertJsonPath('data.moderation_state', 'REJECTED')->assertJsonPath('data.policy_reason', 'Replies can\'t contain links.');
    Notification::assertSentTo($this->s['owner'], ReviewsNotification::class);
});

it('lets inbox staff draft but only review.reply holders approve and send', function (): void {
    $agent = addMember($this->s['ws'], ['viewer']);
    $this->actingAs($agent)->getJson($this->s['base'])->assertForbidden();

    $this->actingAs($this->s['owner']);
    $review = gbpReview($this, $this->s, 'Great flat white and friendly staff.');
    $moderator = addMember($this->s['ws'], ['editor']);
    $this->actingAs($moderator)->postJson("{$this->s['base']}/reviews/{$review['id']}/drafts", ['text' => 'Thank you!'])->assertOk();
    // Editors hold review.reply, contributors don't have inbox access at all.
    $contributor = addMember($this->s['ws'], ['contributor']);
    $reply = GbpReply::query()->firstOrFail();
    $this->actingAs($contributor)->postJson("{$this->s['base']}/replies/{$reply->id}/approve")->assertForbidden();
});

it('changes a profile only with consent, and confirms it by reading it back', function (): void {
    $base = $this->s['base'];
    $this->postJson("{$base}/locations/{$this->s['kiosk']}/changes", ['changes' => ['phone' => '+44 20 7946 0001']])->assertConflict()->assertJsonPath('error.code', 'gbp.unverified');
    $this->postJson("{$base}/locations/{$this->s['oldTown']}/changes", ['changes' => ['title' => 'New name']])->assertUnprocessable();
    $this->postJson("{$base}/locations/{$this->s['oldTown']}/changes", ['changes' => ['website' => 'not a url']])->assertUnprocessable();

    $change = $this->postJson("{$base}/locations/{$this->s['oldTown']}/changes", ['changes' => ['description' => 'Coffee and pastries in the old town.', 'phone' => '+44 20 7946 0002'], 'note' => 'Fill the gaps'])
        ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
    expect(GbpLocation::query()->findOrFail($this->s['oldTown'])->profile['description'])->toBe(''); // nothing sent yet

    $this->postJson("{$base}/changes/{$change}/submit", [])->assertUnprocessable();
    $this->postJson("{$base}/changes/{$change}/submit", ['consent' => true])->assertOk()->assertJsonPath('data.status', 'applied');
    $detail = $this->getJson("{$base}/locations/{$this->s['oldTown']}")->assertOk()->json('data');
    expect($detail['profile']['description'])->toBe('Coffee and pastries in the old town.')
        ->and(collect($detail['health'])->firstWhere('key', 'description')['ok'])->toBeTrue()
        ->and(collect($detail['health'])->firstWhere('key', 'website')['ok'])->toBeFalse();
    $this->postJson("{$base}/changes/{$change}/submit", ['consent' => true])->assertConflict();
});

it('refuses capabilities that are switched off', function (): void {
    $caps = config('gbp.capabilities');
    $caps['gbp.reviews.reply']['fixture'] = false;
    config(['gbp.capabilities' => $caps]);
    $review = gbpReview($this, $this->s, 'Great flat white and friendly staff.');
    $this->postJson("{$this->s['base']}/reviews/{$review['id']}/drafts", ['text' => 'Thanks!'])->assertConflict()->assertJsonPath('error.code', 'gbp.capability_unavailable');
});

it('purges Google content after 30 days and on disconnect', function (): void {
    expect(GbpReview::query()->count())->toBe(5);
    $this->travel(31)->days();
    expect(LocalPresence::purgeExpired())->toBe(['reviews' => 5, 'profiles' => 3])
        ->and(GbpLocation::query()->whereNotNull('profile')->count())->toBe(0);

    $this->postJson("{$this->s['base']}/connections/{$this->s['connection']}/sync")->assertOk()->assertJsonPath('data.reviews', 5);
    $this->deleteJson("{$this->s['base']}/connections/{$this->s['connection']}")->assertNoContent();
    expect(GbpConnection::query()->count())->toBe(0)->and(GbpLocation::query()->count())->toBe(0)->and(GbpReview::query()->count())->toBe(0);
});

it('brings in new reviews from the fixture and notifies repliers', function (): void {
    $this->postJson("{$this->s['base']}/fixture/reviews", ['location_id' => $this->s['riverside'], 'rating' => 4, 'comment' => 'Lovely pastries.'])
        ->assertOk()->assertJsonPath('data.new_reviews', 1);
    expect(gbpReview($this, $this->s, 'Lovely pastries.')['rating'])->toBe(4);
    Notification::assertSentTo($this->s['owner'], ReviewsNotification::class);
});
