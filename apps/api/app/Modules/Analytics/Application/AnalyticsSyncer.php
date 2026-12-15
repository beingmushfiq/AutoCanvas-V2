<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Application;

use App\Modules\Analytics\Domain\MetricObservation;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\SocialConnections\Application\AccountStreamSync;
use App\Modules\SocialConnections\Connectors\AnalyticsConnector;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\ProviderConnector;
use App\Modules\SocialConnections\Domain\ProviderSyncState;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Shared\Http\Errors\ApiException;
use Carbon\CarbonImmutable;

/**
 * Pulls daily account metrics (complete UTC days, up to 30 days back on first run) and lifetime
 * metrics for posts AutoCanvas published in the last 90 days (E10-02). Re-pulls update in place.
 */
final class AnalyticsSyncer
{
    public const STREAM = 'analytics';

    public function __construct(private readonly AccountStreamSync $sync, private readonly ConnectorRegistry $registry) {}

    public function supports(SocialAccount $account): bool
    {
        return ($this->registry->available()[$account->provider_key] ?? null) instanceof AnalyticsConnector;
    }

    public function sync(SocialAccount $account): ProviderSyncState
    {
        return $this->sync->run($account, self::STREAM, ['analytics.account.read'], 60, function (ProviderConnector $connector, string $token, ?array $cursor) use ($account): array {
            if (! $connector instanceof AnalyticsConnector) {
                throw new ApiException('capability.unavailable', 'This network doesn\'t share analytics with apps.', 409);
            }
            $simulated = $account->provider_key === 'test_network';
            $yesterday = CarbonImmutable::now('UTC')->subDay()->startOfDay();
            $last = is_string($cursor['last_day'] ?? null) ? CarbonImmutable::parse($cursor['last_day'], 'UTC') : null;
            // Re-read the last two days: networks often revise recent numbers.
            $from = $last === null ? $yesterday->subDays(29) : $last->subDay();
            if ($from->lte($yesterday)) {
                foreach ($connector->accountMetrics($token, $account->provider_account_id, $from, $yesterday) as $p) {
                    if (isset(MetricCatalog::METRICS[$p['metric']]) && MetricCatalog::METRICS[$p['metric']]['scope'] === 'account') {
                        $this->store($account, null, $p['metric'], 'day', $p['date'], $p['value'], $simulated);
                    }
                }
            }
            $this->syncPosts($connector, $account, $token, $simulated);

            return ['last_day' => $yesterday->toDateString()];
        });
    }

    private function syncPosts(AnalyticsConnector $connector, SocialAccount $account, string $token, bool $simulated): void
    {
        $capability = $account->capabilities()->where('capability_key', 'analytics.content.read')->first();
        if ($capability === null || $capability->status !== 'available') {
            return; // account metrics still count; post metrics show as unavailable with the reason
        }
        $destinations = PublishingDestination::query()->where('social_account_id', $account->id)->where('status', PublishingDestination::PUBLISHED)
            ->whereNotNull('provider_post_id')->where('published_at', '>=', now()->subDays(90))->get()->keyBy('provider_post_id');
        if ($destinations->isEmpty()) {
            return;
        }
        foreach (array_chunk($destinations->keys()->all(), 50) as $ids) {
            foreach ($connector->postMetrics($token, $account->provider_account_id, array_map('strval', $ids)) as $p) {
                $key = MetricCatalog::POST_METRICS[$p['metric']] ?? null;
                $destination = $destinations->get($p['post_id']);
                if ($key !== null && $destination !== null) {
                    $this->store($account, $destination->id, $key, 'lifetime', 'lifetime', $p['value'], $simulated);
                }
            }
        }
    }

    private function store(SocialAccount $account, ?string $destinationId, string $metric, string $granularity, string $period, int $value, bool $simulated): void
    {
        MetricObservation::query()->updateOrCreate(
            ['social_account_id' => $account->id, 'scope_key' => $destinationId ?? 'account', 'metric_key' => $metric, 'granularity' => $granularity, 'period_key' => $period],
            [
                'workspace_id' => $account->workspace_id, 'publishing_destination_id' => $destinationId,
                'period_start' => $granularity === 'day' ? $period : null, 'value' => $value, 'is_simulated' => $simulated,
                'definition_version' => MetricCatalog::VERSION, 'captured_at' => now(),
            ],
        );
    }
}
