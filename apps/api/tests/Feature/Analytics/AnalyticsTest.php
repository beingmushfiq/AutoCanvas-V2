<?php

declare(strict_types=1);

use App\Modules\Analytics\Application\AnalyticsSyncer;
use App\Modules\Analytics\Domain\MetricObservation;
use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\SocialConnections\Domain\AccountCapability;
use App\Modules\SocialConnections\Domain\ProviderSyncState;
use App\Modules\SocialConnections\Domain\SocialAccount;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-15 12:00:00', 'UTC'));
    $this->s = publishingSetup($this);
    $this->url = "/api/v1/workspaces/{$this->s['ws']->id}/analytics";
});

function accountRow(array $overview, string $name): array
{
    return collect($overview['accounts'])->firstWhere('account.name', $name);
}

it('reports daily account metrics with period, source and freshness', function (): void {
    $overview = $this->getJson("{$this->url}/overview?from=2026-12-01&to=2026-12-14")->assertOk()->json('data');

    $row = accountRow($overview, 'Test Business Page');
    expect($overview['period'])->toBe(['from' => '2026-12-01', 'to' => '2026-12-14', 'timezone' => 'UTC'])
        ->and($row['is_simulated'])->toBeTrue()
        ->and($row['metrics']['impressions']['status'])->toBe('available')
        ->and($row['metrics']['impressions']['series'])->toHaveCount(14)
        ->and($row['metrics']['impressions']['summary'])->toBe(array_sum(array_column($row['metrics']['impressions']['series'], 'value')))
        ->and($row['metrics']['followers']['summary'])->toBe(end($row['metrics']['followers']['series'])['value'])
        ->and($row['metrics']['impressions']['captured_at'])->not->toBeNull()
        ->and(collect($overview['definitions'])->firstWhere('key', 'impressions')['comparable'])->toBeFalse();
});

it('tells unavailable, not collected and zero apart', function (): void {
    AccountCapability::query()->where('social_account_id', $this->s['creator'])->where('capability_key', 'analytics.account.read')
        ->update(['status' => 'scope_missing', 'reason' => 'Reconnect and allow: insights.read.']);

    $overview = $this->getJson("{$this->url}/overview?from=2026-12-14&to=2026-12-15")->json('data');

    $creator = accountRow($overview, 'Test Creator Profile');
    $business = accountRow($overview, 'Test Business Page');
    expect($creator['metrics']['impressions'])->toMatchArray(['status' => 'unavailable', 'reason' => 'Reconnect and allow: insights.read.', 'summary' => null])
        // Today isn't a complete day yet: not collected, not zero.
        ->and(end($business['metrics']['impressions']['series']))->toBe(['date' => '2026-12-15', 'value' => null])
        // Posts published is counted by AutoCanvas: a real zero.
        ->and($business['metrics']['posts_published']['summary'])->toBe(0);
});

it('updates numbers in place when they are pulled again', function (): void {
    $account = SocialAccount::query()->findOrFail($this->s['business']);
    app(AnalyticsSyncer::class)->sync($account);
    $count = MetricObservation::query()->count();

    $this->travel(2)->hours();
    ProviderSyncState::query()->update(['next_sync_at' => now()->subMinute()]);
    app(AnalyticsSyncer::class)->sync($account);

    expect(MetricObservation::query()->count())->toBe($count);
});

it('collects performance for posts AutoCanvas published', function (): void {
    $item = approvedContent($this, $this->s);
    $this->postJson("/api/v1/workspaces/{$this->s['ws']->id}/content/{$item['id']}/schedule", ['version_id' => $item['current_version']['id'], 'publish_now' => true])->assertOk();
    app(AnalyticsSyncer::class)->sync(SocialAccount::query()->findOrFail($this->s['business']));

    $rows = $this->getJson("{$this->url}/content")->assertOk()->json('data');
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['title'])->toBe('Launch post')
        ->and($rows[0]['metrics']['post_likes']['status'])->toBe('available')
        ->and($rows[0]['metrics']['post_likes']['value'])->toBeInt();
    $overview = $this->getJson("{$this->url}/overview")->json('data');
    expect(accountRow($overview, 'Test Business Page')['metrics']['posts_published']['summary'])->toBe(1);
});

it('exports a CSV with provenance, guarded against formula injection', function (): void {
    SocialAccount::query()->whereKey($this->s['business'])->update(['display_name' => '=HYPERLINK("http://evil")']);
    $this->getJson("{$this->url}/overview?from=2026-12-10&to=2026-12-14");

    $csv = $this->get("{$this->url}/export?from=2026-12-10&to=2026-12-14")->assertOk()->streamedContent();

    $lines = array_map('str_getcsv', array_filter(explode("\n", $csv)));
    expect($lines[0])->toBe(['account', 'network', 'metric', 'definition', 'scope', 'period', 'value', 'source', 'simulated', 'captured_at_utc', 'definition_version'])
        ->and(collect($lines)->pluck(0)->contains("'=HYPERLINK(\"http://evil\")"))->toBeTrue()
        ->and(collect($lines)->pluck(8)->unique()->values()->all())->toContain('yes');
    expect(AuditEvent::query()->where('action', 'analytics.exported')->count())->toBe(1);
});

it('limits analytics to people allowed to see it, and exports to those allowed to export', function (): void {
    $viewer = addMember($this->s['ws'], ['viewer']);
    $contributor = addMember($this->s['ws'], ['contributor']);

    $this->actingAs($viewer)->getJson("{$this->url}/overview")->assertOk();
    $this->actingAs($viewer)->get("{$this->url}/export")->assertForbidden();
    $this->actingAs($contributor)->get("{$this->url}/export")->assertForbidden();
});
