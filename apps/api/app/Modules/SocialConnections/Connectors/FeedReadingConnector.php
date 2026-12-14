<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

use App\Modules\Feed\Application\FeedEntry;

/** A provider that can list a connected account's own recent posts (capability feed.read_connected). */
interface FeedReadingConnector
{
    /**
     * Posts newer than the cursor, oldest first, with the cursor to store for next time.
     *
     * @return array{entries: list<FeedEntry>, cursor: string|null}
     */
    public function fetchFeed(string $accessToken, string $providerAccountId, ?string $cursor): array;
}
