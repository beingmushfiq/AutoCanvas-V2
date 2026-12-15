<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

use Carbon\CarbonImmutable;

/** Account and post metrics (capabilities analytics.account.read, analytics.content.read). */
interface AnalyticsConnector
{
    /**
     * Daily account metrics for each day in the range (inclusive, UTC).
     *
     * @return list<array{metric: string, date: string, value: int}>
     */
    public function accountMetrics(string $accessToken, string $providerAccountId, CarbonImmutable $from, CarbonImmutable $to): array;

    /**
     * Lifetime metrics for posts published by the account.
     *
     * @param  list<string>  $providerPostIds
     * @return list<array{post_id: string, metric: string, value: int}>
     */
    public function postMetrics(string $accessToken, string $providerAccountId, array $providerPostIds): array;
}
