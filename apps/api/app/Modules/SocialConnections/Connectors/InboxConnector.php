<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

/** Comments on the account's own posts (capabilities comments.read, comments.reply). */
interface InboxConnector
{
    /**
     * Comments newer than the cursor, oldest first.
     *
     * @return array{comments: list<InboxComment>, cursor: string|null}
     */
    public function fetchComments(string $accessToken, string $providerAccountId, ?string $cursor): array;

    /**
     * Replies to a comment; the same idempotency key never creates a second reply.
     *
     * @return string the reply's external id
     *
     * @throws ConnectorException
     */
    public function replyToComment(string $accessToken, string $providerAccountId, string $commentExternalId, string $text, string $idempotencyKey): string;
}
