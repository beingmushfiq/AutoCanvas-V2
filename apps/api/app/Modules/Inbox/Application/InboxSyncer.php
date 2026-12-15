<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Application;

use App\Modules\Automation\Application\AutomationEvents;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\Inbox\Domain\InboxMessage;
use App\Modules\SocialConnections\Application\AccountStreamSync;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\InboxConnector;
use App\Modules\SocialConnections\Connectors\ProviderConnector;
use App\Modules\SocialConnections\Domain\ProviderSyncState;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Shared\Http\Errors\ApiException;

/** Pulls new comments into conversations (E09-04). */
final class InboxSyncer
{
    public const STREAM = 'inbox';

    public function __construct(private readonly AccountStreamSync $sync) {}

    public function supports(SocialAccount $account): bool
    {
        return (app(ConnectorRegistry::class)->available()[$account->provider_key] ?? null) instanceof InboxConnector;
    }

    public function sync(SocialAccount $account): ProviderSyncState
    {
        return $this->sync->run($account, self::STREAM, ['comments.read'], 5, function (ProviderConnector $connector, string $token, ?array $cursor) use ($account): array {
            if (! $connector instanceof InboxConnector) {
                throw new ApiException('capability.unavailable', 'This network doesn\'t share comments with apps.', 409);
            }
            $page = $connector->fetchComments($token, $account->provider_account_id, is_string($cursor['cursor'] ?? null) ? $cursor['cursor'] : null);
            foreach ($page['comments'] as $comment) {
                $conversation = InboxConversation::query()->firstOrCreate(
                    ['social_account_id' => $account->id, 'external_id' => $comment->parentExternalId ?? $comment->externalId],
                    [
                        'workspace_id' => $account->workspace_id, 'brand_id' => $account->brand_id,
                        'post_external_id' => $comment->postExternalId, 'post_url' => $comment->postUrl,
                        'post_excerpt' => $comment->postExcerpt === null ? null : mb_substr($comment->postExcerpt, 0, 300),
                        'author_name' => mb_substr($comment->authorName, 0, 200), 'author_handle' => $comment->authorHandle,
                        'last_message_at' => $comment->createdAt,
                    ],
                );
                $exists = InboxMessage::query()->where('inbox_conversation_id', $conversation->id)->where('external_id', $comment->externalId)->exists();
                if ($exists) {
                    continue;
                }
                $message = InboxMessage::query()->create([
                    'workspace_id' => $account->workspace_id, 'inbox_conversation_id' => $conversation->id,
                    'direction' => $comment->fromAccount ? 'out' : 'in', 'external_id' => $comment->externalId,
                    'author_name' => mb_substr($comment->authorName, 0, 200), 'body' => mb_substr($comment->text, 0, 10000),
                    'status' => $comment->fromAccount ? 'sent' : 'received', 'occurred_at' => $comment->createdAt,
                ]);
                if (! $comment->fromAccount) {
                    // A new message reopens a finished conversation.
                    $conversation->forceFill(['unread' => true, 'status' => 'open', 'last_message_at' => max($conversation->last_message_at, $comment->createdAt)])->save();
                    app(AutomationEvents::class)->emit('comment.received', $account->workspace_id, "comment:{$message->id}", [
                        'conversation_id' => $conversation->id, 'message_id' => $message->id, 'account_id' => $account->id,
                        'brand_id' => $conversation->brand_id, 'text' => $comment->text, 'title' => "Comment from {$comment->authorName}",
                    ], $comment->createdAt);
                }
            }

            return ['cursor' => $page['cursor']];
        });
    }
}
