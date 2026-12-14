<?php

declare(strict_types=1);

use App\Modules\Content\Domain\ContentApproval;
use App\Modules\Publishing\Domain\PublishingAttempt;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\Publishing\Jobs\PublishDestination;
use App\Modules\SocialConnections\Domain\SocialConnection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    $this->s = publishingSetup($this);
    $this->base = "/api/v1/workspaces/{$this->s['ws']->id}/content";
});

/** Posts the test network actually holds. */
function networkPosts(): array
{
    return PublishingDestination::query()->pluck('idempotency_key')
        ->map(fn ($k) => Cache::get("test-network:post:{$k}"))->filter()->values()->all();
}

function publishNowExpecting($test, array $item, int $status): void
{
    $test->postJson("{$test->base}/{$item['id']}/schedule", ['version_id' => $item['current_version']['id'], 'publish_now' => true])
        ->assertStatus($status)->assertJsonPath('error.code', 'content.invalid');
}

function publishNow($test, array $item): array
{
    return $test->postJson("{$test->base}/{$item['id']}/schedule", ['version_id' => $item['current_version']['id'], 'publish_now' => true])
        ->assertOk()->json('data');
}

it('only schedules approved content', function (): void {
    $item = draftContent($this, $this->s);

    $this->postJson("{$this->base}/{$item['id']}/schedule", ['version_id' => $item['current_version']['id'], 'publish_now' => true])
        ->assertStatus(409)->assertJsonPath('error.code', 'content.not_approved');
});

it('schedules in the chosen time zone and publishes when due', function (): void {
    $this->travelTo(Carbon::parse('2026-12-14 00:00:00', 'UTC'));
    $item = approvedContent($this, $this->s);

    $scheduled = $this->postJson("{$this->base}/{$item['id']}/schedule", [
        'version_id' => $item['current_version']['id'], 'scheduled_local' => '2026-12-14T09:30', 'timezone' => 'Asia/Dhaka',
    ])->assertOk()->json('data');
    expect($scheduled['status'])->toBe('scheduled')
        ->and($scheduled['destinations'][0]['scheduled_at'])->toBe('2026-12-14T03:30:00+00:00')
        ->and($scheduled['destinations'][0]['timezone'])->toBe('Asia/Dhaka');

    $this->artisan('publishing:dispatch-due');
    expect(networkPosts())->toBe([]); // not due yet

    $this->travelTo(Carbon::parse('2026-12-14 03:31:00', 'UTC'));
    $this->artisan('publishing:dispatch-due');
    $done = $this->getJson("{$this->base}/{$item['id']}")->json('data');
    expect($done['status'])->toBe('published')->and($done['destinations'][0]['provider_url'])->toContain('/dev/test-network/posts/');
});

it('rejects times in the past and invalid zones', function (): void {
    $item = approvedContent($this, $this->s);
    $url = "{$this->base}/{$item['id']}/schedule";

    $this->postJson($url, ['version_id' => $item['current_version']['id'], 'scheduled_local' => '2020-01-01T09:00', 'timezone' => 'UTC'])->assertStatus(422);
    $this->postJson($url, ['version_id' => $item['current_version']['id'], 'scheduled_local' => '2030-01-01T09:00', 'timezone' => 'Mars/Base'])->assertStatus(422);
});

it('publishes each destination independently and reports partial success', function (): void {
    $item = approvedContent($this, $this->s, ['destinations' => [
        ['social_account_id' => $this->s['business']],
        ['social_account_id' => $this->s['creator'], 'text_override' => 'Rejected here [tn:reject]'],
    ]]);

    $result = publishNow($this, $item);

    $by = collect($result['destinations'])->keyBy('account_name');
    expect($result['status'])->toBe('partially_published')
        ->and($by['Test Business Page']['status'])->toBe('published')
        ->and($by['Test Creator Profile']['status'])->toBe('failed')
        ->and($by['Test Creator Profile']['can_retry'])->toBeTrue()
        ->and(networkPosts())->toHaveCount(1);
});

it('never publishes twice after a timeout: it checks with the network first', function (): void {
    $item = approvedContent($this, $this->s, ['text' => 'Hello [tn:timeout]']);

    $result = publishNow($this, $item);
    $destination = $result['destinations'][0];
    expect($destination['status'])->toBe('unknown_outcome')->and($destination['can_check'])->toBeTrue();

    // Retrying is refused until the outcome is known.
    $this->postJson("{$this->base}/{$item['id']}/destinations/{$destination['id']}/retry")
        ->assertStatus(409)->assertJsonPath('error.code', 'publishing.check_first');

    $checked = $this->postJson("{$this->base}/{$item['id']}/destinations/{$destination['id']}/check")->assertOk()->json('data');
    expect($checked['destinations'][0]['status'])->toBe('published')
        ->and(networkPosts())->toHaveCount(1)
        ->and(PublishingAttempt::query()->count())->toBe(1);
});

it('follows a post the network is still processing', function (): void {
    $item = approvedContent($this, $this->s, ['text' => 'Video soon [tn:processing]']);
    $destination = publishNow($this, $item)['destinations'][0];
    expect($destination['status'])->toBe('provider_processing');

    $first = $this->postJson("{$this->base}/{$item['id']}/destinations/{$destination['id']}/check")->json('data.destinations.0.status');
    $second = $this->postJson("{$this->base}/{$item['id']}/destinations/{$destination['id']}/check")->json('data.destinations.0.status');

    expect([$first, $second])->toBe(['provider_processing', 'published']);
});

it('backs off after a rate limit and succeeds on retry', function (): void {
    $item = approvedContent($this, $this->s, ['text' => 'Busy day [tn:ratelimit]']);

    $destination = publishNow($this, $item)['destinations'][0];
    expect($destination['status'])->toBe('scheduled');
    $row = PublishingDestination::query()->findOrFail($destination['id']);
    expect($row->next_attempt_at?->gte(now()->addSeconds(29)))->toBeTrue();

    $this->artisan('publishing:dispatch-due'); // too early: nothing happens
    expect($row->fresh()?->attempt_count)->toBe(1);

    $this->travel(31)->seconds();
    $this->artisan('publishing:dispatch-due');
    expect($row->fresh()?->status)->toBe('published')->and($row->fresh()?->attempt_count)->toBe(2)->and(networkPosts())->toHaveCount(1);
});

it('treats duplicate job delivery as harmless', function (): void {
    $item = approvedContent($this, $this->s);
    $this->postJson("{$this->base}/{$item['id']}/schedule", ['version_id' => $item['current_version']['id'], 'scheduled_local' => now()->addMinute()->format('Y-m-d\TH:i'), 'timezone' => 'UTC'])->assertOk();
    $id = PublishingDestination::query()->sole()->id;
    $this->travel(2)->minutes();

    PublishDestination::dispatch($id);
    PublishDestination::dispatch($id);
    $this->artisan('publishing:dispatch-due');

    expect(PublishingAttempt::query()->count())->toBe(1)->and(networkPosts())->toHaveCount(1);
});

it('cancels scheduled publishing when the content is edited', function (): void {
    $item = approvedContent($this, $this->s);
    $this->postJson("{$this->base}/{$item['id']}/schedule", ['version_id' => $item['current_version']['id'], 'scheduled_local' => now()->addHour()->format('Y-m-d\TH:i'), 'timezone' => 'UTC'])->assertOk();

    $this->postJson("{$this->base}/{$item['id']}/versions", ['base_version_id' => $item['current_version']['id'], 'text' => 'Edited'])->assertCreated();
    $this->travel(2)->hours();
    $this->artisan('publishing:dispatch-due');

    expect(PublishingDestination::query()->sole()->status)->toBe('cancelled')->and(networkPosts())->toBe([]);
});

it('re-checks approval immediately before publishing', function (): void {
    $item = approvedContent($this, $this->s);
    $this->postJson("{$this->base}/{$item['id']}/schedule", ['version_id' => $item['current_version']['id'], 'scheduled_local' => now()->addHour()->format('Y-m-d\TH:i'), 'timezone' => 'UTC'])->assertOk();
    ContentApproval::query()->update(['status' => 'invalidated']); // e.g. revoked out of band

    $this->travel(2)->hours();
    $this->artisan('publishing:dispatch-due');

    $d = PublishingDestination::query()->sole();
    expect($d->status)->toBe('cancelled')->and($d->last_error_code)->toBe('cancelled.not_approved')->and(networkPosts())->toBe([]);
});

it('stops when the connection needs reconnecting, and can be retried afterwards', function (): void {
    $item = approvedContent($this, $this->s);
    $this->postJson("{$this->base}/{$item['id']}/schedule", ['version_id' => $item['current_version']['id'], 'scheduled_local' => now()->addHour()->format('Y-m-d\TH:i'), 'timezone' => 'UTC'])->assertOk();
    SocialConnection::query()->update(['status' => 'needs_reauthorization']); // access revoked before it was due

    $this->travel(2)->hours();
    $this->artisan('publishing:dispatch-due');
    $destination = PublishingDestination::query()->sole();
    expect($destination->status)->toBe('needs_reauthorization')->and(networkPosts())->toBe([]);

    SocialConnection::query()->update(['status' => 'active']);
    $this->postJson("{$this->base}/{$item['id']}/destinations/{$destination->id}/retry")->assertOk();
    expect($destination->fresh()?->status)->toBe('published');
});

it('refuses to schedule while an account needs reconnecting', function (): void {
    $item = approvedContent($this, $this->s);
    SocialConnection::query()->update(['status' => 'needs_reauthorization']);

    publishNowExpecting($this, $item, 422);
});

it('recovers a claim whose worker died by checking with the network, never re-sending', function (): void {
    $item = approvedContent($this, $this->s);
    $this->postJson("{$this->base}/{$item['id']}/schedule", ['version_id' => $item['current_version']['id'], 'scheduled_local' => now()->addHour()->format('Y-m-d\TH:i'), 'timezone' => 'UTC'])->assertOk();
    PublishingDestination::query()->update(['status' => 'publishing', 'locked_until' => now()->subMinute()]);

    $this->artisan('publishing:dispatch-due');

    // Nothing was sent, so the check finds no post and requeues safely.
    $d = PublishingDestination::query()->sole();
    expect($d->status)->toBe('scheduled')->and(PublishingAttempt::query()->count())->toBe(0);
});

it('strips EXIF metadata from images before they leave AutoCanvas', function (): void {
    $bytes = jpegWithExif();
    expect($bytes)->toContain('Exif');
    $image = readyMedia($this, $this->s['ws'], $bytes);
    $item = approvedContent($this, $this->s, ['media_asset_ids' => [$image]]);

    expect(publishNow($this, $item)['status'])->toBe('published');

    $published = collect($this->storage->objects)->filter(fn ($o, $key) => str_contains($key, '/publish.'))->first();
    expect($published)->not->toBeNull()->and($published['bytes'])->not->toContain('Exif');
});

it('shows the calendar and what needs attention', function (): void {
    $ok = approvedContent($this, $this->s);
    publishNow($this, $ok);
    $failed = approvedContent($this, $this->s, ['title' => 'Bad', 'text' => 'No [tn:reject]']);
    publishNow($this, $failed);
    $later = approvedContent($this, $this->s, ['title' => 'Later']);
    $this->postJson("{$this->base}/{$later['id']}/schedule", ['version_id' => $later['current_version']['id'], 'scheduled_local' => now()->addDay()->format('Y-m-d\TH:i'), 'timezone' => 'UTC'])->assertOk();

    $calendar = $this->getJson("/api/v1/workspaces/{$this->s['ws']->id}/calendar?".http_build_query(['from' => now()->subDay()->toIso8601String(), 'to' => now()->addDays(3)->toIso8601String()]))
        ->assertOk()->json('data');
    expect(collect($calendar)->pluck('status')->sort()->values()->all())->toBe(['failed', 'published', 'scheduled']);

    $overview = $this->getJson("/api/v1/workspaces/{$this->s['ws']->id}/overview")->assertOk()->json('data');
    expect($overview['failed_destinations'])->toBe(1)->and($overview['upcoming'][0]['title'])->toBe('Later');
});
