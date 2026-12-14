<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

/**
 * Publishing methods (docs/INTEGRATIONS.md §4, §8). Separate from ProviderConnector so providers
 * without publishing simply don't implement it.
 */
interface PublishingConnector
{
    /** @return array{max_text_length: int, max_media: int, media_types: list<string>} */
    public function publishingLimits(): array;

    /** @throws ConnectorException (unknownOutcome=true when the result can't be known) */
    public function publish(string $accessToken, PublishRequest $request): PublishResult;

    /** Looks the post up by idempotency key. Null when the provider has no such post. */
    public function reconcile(string $accessToken, string $providerAccountId, string $idempotencyKey): ?PublishResult;
}
