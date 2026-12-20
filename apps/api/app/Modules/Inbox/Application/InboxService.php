<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Collaboration\Application\CommentService;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\Inbox\Domain\InboxMessage;
use App\Modules\Inbox\Notifications\InboxAssignedNotification;
use App\Modules\SocialConnections\Application\CapabilityGuard;
use App\Modules\SocialConnections\Application\CredentialManager;
use App\Modules\SocialConnections\Connectors\ConnectorException;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\InboxConnector;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Assignment, status, drafts and replies (E09-05). A reply is only ever sent by a person with
 * inbox.moderate; AI can suggest text but never sends. Each reply has one idempotency key for
 * its life, so retrying an unconfirmed send can't post twice on networks that honour it.
 */
final class InboxService
{
    public function __construct(
        private readonly CommentService $members,
        private readonly CapabilityGuard $capabilities,
        private readonly CredentialManager $credentials,
        private readonly ConnectorRegistry $registry,
        private readonly AuditLog $audit,
    ) {}

    public function assign(WorkspaceContext $ctx, InboxConversation $conversation, ?string $userId): InboxConversation
    {
        if ($userId !== null) {
            $member = $this->members->membersWith($ctx, 'inbox.moderate')->get($userId)
                ?? throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['assigned_to' => ['Choose someone who can handle the inbox.']]]);
            if ($conversation->assigned_to !== $userId && $userId !== $ctx->user->id) {
                $member->notify(new InboxAssignedNotification($conversation, $ctx->user->name));
            }
        }
        $conversation->forceFill(['assigned_to' => $userId])->save();

        return $conversation;
    }

    public function saveDraft(WorkspaceContext $ctx, InboxConversation $conversation, string $text): InboxMessage
    {
        $draft = $this->draft($conversation) ?? new InboxMessage([
            'workspace_id' => $conversation->workspace_id, 'inbox_conversation_id' => $conversation->id,
            'direction' => 'out', 'status' => 'draft', 'created_by' => $ctx->user->id,
        ]);
        $draft->forceFill(['body' => $text, 'status' => 'draft', 'author_name' => $conversation->account->display_name, 'occurred_at' => now()])->save();

        return $draft;
    }

    /** Contributors draft replies for moderator approval without sending them directly. */
    public function submitDraftForApproval(WorkspaceContext $ctx, InboxConversation $conversation, string $text): InboxMessage
    {
        $draft = $this->pendingDraft($conversation) ?? $this->draft($conversation) ?? new InboxMessage([
            'workspace_id' => $conversation->workspace_id, 'inbox_conversation_id' => $conversation->id,
            'direction' => 'out', 'created_by' => $ctx->user->id,
        ]);
        $draft->forceFill([
            'body' => $text,
            'status' => 'pending_approval',
            'author_name' => $ctx->user->name,
            'created_by' => $ctx->user->id,
            'occurred_at' => now(),
        ])->save();
        $this->audit->record('inbox.draft_submitted', $ctx->workspace, $conversation, ['account_id' => $conversation->social_account_id]);

        return $draft;
    }

    public function send(WorkspaceContext $ctx, InboxConversation $conversation, string $text): InboxMessage
    {
        $account = $conversation->account;
        $this->capabilities->ensure($account, 'comments.reply');
        $connector = $this->registry->get($account->provider_key);
        if (! $connector instanceof InboxConnector) {
            throw new ApiException('capability.unavailable', 'This network doesn\'t accept replies from apps.', 409);
        }

        // Reuse the draft (and its key) so a retry after an unconfirmed send is the same reply.
        $message = DB::transaction(function () use ($ctx, $conversation, $text): InboxMessage {
            $message = $this->draft($conversation) ?? $this->pendingDraft($conversation) ?? InboxMessage::query()->where('inbox_conversation_id', $conversation->id)
                ->where('direction', 'out')->whereIn('status', ['unknown', 'failed'])->latest('updated_at')->first();
            if ($message !== null && $message->status === 'unknown' && $message->body !== $text) {
                throw new ApiException('inbox.check_first', 'The last reply wasn\'t confirmed. Check the post before sending different text.', 409);
            }
            $message ??= new InboxMessage(['workspace_id' => $conversation->workspace_id, 'inbox_conversation_id' => $conversation->id, 'direction' => 'out', 'created_by' => $ctx->user->id]);
            $message->forceFill([
                'body' => $text, 'author_name' => $conversation->account->display_name, 'status' => 'sending', 'sent_by' => $ctx->user->id,
                'idempotency_key' => $message->idempotency_key ?? (string) Str::uuid7(), 'error' => null, 'occurred_at' => now(),
            ])->save();

            return $message;
        });

        $parent = InboxMessage::query()->where('inbox_conversation_id', $conversation->id)->where('direction', 'in')->oldest('occurred_at')->value('external_id');
        try {
            $externalId = $connector->replyToComment(
                $this->credentials->accessToken($account->connection), $account->provider_account_id,
                (string) ($parent ?? $conversation->external_id), $text, (string) $message->idempotency_key,
            );
            $message->forceFill(['status' => 'sent', 'external_id' => $externalId, 'occurred_at' => now()])->save();
            $conversation->forceFill(['status' => 'done', 'unread' => false, 'last_message_at' => now()])->save();
        } catch (ConnectorException $e) {
            $message->forceFill(['status' => $e->unknownOutcome ? 'unknown' : 'failed', 'error' => mb_substr($e->getMessage(), 0, 300)])->save();
        }
        $this->audit->record('inbox.reply_sent', $ctx->workspace, $conversation, ['status' => $message->status, 'account_id' => $account->id]);

        return $message;
    }

    public function draft(InboxConversation $conversation): ?InboxMessage
    {
        return InboxMessage::query()->where('inbox_conversation_id', $conversation->id)->where('direction', 'out')->where('status', 'draft')->first();
    }

    public function pendingDraft(InboxConversation $conversation): ?InboxMessage
    {
        return InboxMessage::query()->where('inbox_conversation_id', $conversation->id)->where('direction', 'out')->where('status', 'pending_approval')->latest('occurred_at')->first();
    }
}
