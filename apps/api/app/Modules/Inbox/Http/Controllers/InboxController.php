<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Http\Controllers;

use App\Modules\Ai\Application\GenerationService;
use App\Modules\Inbox\Application\InboxService;
use App\Modules\Inbox\Application\InboxSyncer;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\Inbox\Domain\InboxMessage;
use App\Modules\Inbox\Domain\InboxSavedReply;
use App\Modules\Inbox\Jobs\SyncAccountStream;
use App\Modules\SocialConnections\Application\AccountStreamSync;
use App\Modules\SocialConnections\Application\CapabilityGuard;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\CursorPage;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class InboxController
{
    public function __construct(
        private readonly InboxService $inbox,
        private readonly InboxSyncer $syncer,
        private readonly AccountStreamSync $streams,
        private readonly CapabilityGuard $guard,
    ) {}

    public function index(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $f = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'done', 'all'])],
            'assigned' => ['sometimes', Rule::in(['me', 'unassigned', 'all'])],
            'account_id' => ['sometimes', 'uuid'],
            'brand_id' => ['sometimes', 'uuid'],
            'cursor' => ['sometimes', 'string', 'max:500'],
        ]);
        $this->prime($ctx->workspace);
        $status = $f['status'] ?? 'open';
        $page = InboxConversation::query()->where('workspace_id', $ctx->workspace->id)->with(['account', 'assignee'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when(($f['assigned'] ?? 'all') === 'me', fn ($q) => $q->where('assigned_to', $ctx->user->id))
            ->when(($f['assigned'] ?? 'all') === 'unassigned', fn ($q) => $q->whereNull('assigned_to'))
            ->when(isset($f['account_id']), fn ($q) => $q->where('social_account_id', $f['account_id']))
            ->when(isset($f['brand_id']), fn ($q) => $q->where('brand_id', $f['brand_id']))
            ->orderByDesc('last_message_at')->orderByDesc('id')->cursorPaginate(30, ['*'], 'cursor', $f['cursor'] ?? null);
        $latest = InboxMessage::query()->whereIn('inbox_conversation_id', collect($page->items())->pluck('id'))->where('direction', 'in')
            ->orderBy('occurred_at')->get()->groupBy('inbox_conversation_id');

        return new JsonResponse([
            'data' => collect($page->items())->map(fn (InboxConversation $c) => self::summary($c, $latest->get($c->id)?->last()))->all(),
            'meta' => CursorPage::meta($page) + ['unread' => InboxConversation::query()->where('workspace_id', $ctx->workspace->id)->where('status', 'open')->where('unread', true)->count()],
        ]);
    }

    public function show(Workspace $workspace, InboxConversation $inboxConversation): JsonResponse
    {
        $inboxConversation->forceFill(['unread' => false])->save();

        return new JsonResponse(['data' => $this->detail($inboxConversation)]);
    }

    public function update(Request $request, WorkspaceContext $ctx, Workspace $workspace, InboxConversation $inboxConversation): JsonResponse
    {
        $data = $request->validate(['status' => ['sometimes', Rule::in(['open', 'done'])], 'assigned_to' => ['sometimes', 'nullable', 'uuid']]);
        if (array_key_exists('assigned_to', $data)) {
            $this->inbox->assign($ctx, $inboxConversation, is_string($data['assigned_to']) ? $data['assigned_to'] : null);
        }
        if (isset($data['status'])) {
            $inboxConversation->forceFill(['status' => $data['status']])->save();
        }

        return new JsonResponse(['data' => $this->detail($inboxConversation->refresh())]);
    }

    public function saveDraft(Request $request, WorkspaceContext $ctx, Workspace $workspace, InboxConversation $inboxConversation): JsonResponse
    {
        $text = (string) $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000']])['body'];
        $this->inbox->saveDraft($ctx, $inboxConversation, $text);

        return new JsonResponse(['data' => $this->detail($inboxConversation->refresh())]);
    }

    public function submitDraft(Request $request, WorkspaceContext $ctx, Workspace $workspace, InboxConversation $inboxConversation): JsonResponse
    {
        $text = (string) $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000']])['body'];
        $this->inbox->submitDraftForApproval($ctx, $inboxConversation, trim($text));

        return new JsonResponse(['data' => $this->detail($inboxConversation->refresh())]);
    }

    public function savedReplies(WorkspaceContext $ctx): JsonResponse
    {
        $rows = InboxSavedReply::query()->where('workspace_id', $ctx->workspace->id)->orderBy('title')->get();

        return new JsonResponse(['data' => $rows->map(fn (InboxSavedReply $r) => self::savedReply($r))->all()]);
    }

    public function storeSavedReply(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:1', 'max:100'],
            'shortcut' => ['nullable', 'string', 'max:40'],
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ]);
        $row = InboxSavedReply::query()->create($data + [
            'workspace_id' => $ctx->workspace->id,
            'created_by' => $ctx->user->id,
        ]);

        return new JsonResponse(['data' => self::savedReply($row)], 201);
    }

    public function updateSavedReply(Request $request, Workspace $workspace, InboxSavedReply $savedReply): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'min:1', 'max:100'],
            'shortcut' => ['sometimes', 'nullable', 'string', 'max:40'],
            'body' => ['sometimes', 'string', 'min:1', 'max:2000'],
        ]);
        $savedReply->fill($data)->save();

        return new JsonResponse(['data' => self::savedReply($savedReply->refresh())]);
    }

    public function destroySavedReply(Workspace $workspace, InboxSavedReply $savedReply): Response
    {
        $savedReply->delete();

        return response()->noContent();
    }

    public function send(Request $request, WorkspaceContext $ctx, Workspace $workspace, InboxConversation $inboxConversation): JsonResponse
    {
        $text = (string) $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000']])['body'];
        $this->inbox->send($ctx, $inboxConversation, trim($text));

        return new JsonResponse(['data' => $this->detail($inboxConversation->refresh())]);
    }

    /** Asks the AI for reply drafts. They land in AI history; nothing is sent. */
    public function suggest(Request $request, WorkspaceContext $ctx, GenerationService $generations, Workspace $workspace, InboxConversation $inboxConversation): JsonResponse
    {
        $data = $request->validate(['provider' => ['required', 'string', 'max:40'], 'billing_mode' => ['required', Rule::in(['auto', 'managed', 'byok'])]]);
        if ($inboxConversation->brand_id === null) {
            throw new ApiException('inbox.no_brand', 'Assign this account to a brand first, so replies can use its voice.', 422);
        }
        $comment = InboxMessage::query()->where('inbox_conversation_id', $inboxConversation->id)->where('direction', 'in')->latest('occurred_at')->value('body');
        $job = $generations->request($ctx, [
            'task_type' => 'reply', 'brand_id' => $inboxConversation->brand_id,
            'instructions' => 'Reply to this comment on our post.', 'draft' => (string) $comment, 'variants' => 2,
            'provider' => (string) $data['provider'], 'billing_mode' => (string) $data['billing_mode'],
        ], (string) Str::uuid7());

        return new JsonResponse(['data' => ['generation_id' => $job->id]], 202);
    }

    /** Which accounts feed the inbox, and why any can't. */
    public function sources(WorkspaceContext $ctx): JsonResponse
    {
        $accounts = SocialAccount::query()->where('workspace_id', $ctx->workspace->id)->where('status', 'active')->with('capabilities')->get();

        return new JsonResponse(['data' => $accounts->map(function (SocialAccount $a): array {
            $state = $this->syncer->supports($a) ? $this->streams->state($a, InboxSyncer::STREAM) : null;
            $reason = $state === null ? 'This network doesn\'t share comments with apps.' : $this->guard->reason($a, 'comments.read');

            return [
                'account_id' => $a->id, 'account_name' => $a->display_name, 'provider' => $a->provider_key,
                'available' => $reason === null,
                'reason' => $reason,
                'last_success_at' => $state?->last_success_at?->toIso8601String(),
                'last_error' => $state?->last_error,
            ];
        })->all()]);
    }

    private function prime(Workspace $workspace): void
    {
        SocialAccount::query()->where('workspace_id', $workspace->id)->where('status', 'active')->get()
            ->filter(fn (SocialAccount $a) => $this->syncer->supports($a))
            ->each(function (SocialAccount $a): void {
                $state = $this->streams->state($a, InboxSyncer::STREAM);
                if ($state->last_attempt_at === null) {
                    SyncAccountStream::dispatch($a->id, InboxSyncer::STREAM);
                }
            });
    }

    /** @return array<string, mixed> */
    private static function summary(InboxConversation $c, ?InboxMessage $latest): array
    {
        return [
            'id' => $c->id,
            'account' => ['id' => $c->social_account_id, 'name' => $c->account->display_name, 'provider' => $c->account->provider_key],
            'is_simulated' => $c->account->provider_key === 'test_network',
            'brand_id' => $c->brand_id,
            'author_name' => $c->author_name,
            'author_handle' => $c->author_handle,
            'preview' => $latest === null ? '' : mb_substr($latest->body, 0, 160),
            'status' => $c->status,
            'unread' => $c->unread,
            'assigned_to' => $c->assignee ? ['id' => $c->assignee->id, 'name' => $c->assignee->name] : null,
            'last_message_at' => $c->last_message_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(InboxConversation $c): array
    {
        $c->load(['account', 'assignee', 'messages']);
        $draft = $c->messages->firstWhere('status', 'draft');
        $pending = $c->messages->where('status', 'pending_approval')->last();
        $replyReason = $this->guard->reason($c->account, 'comments.reply');

        return self::summary($c, $c->messages->where('direction', 'in')->last()) + [
            'post' => ['url' => $c->post_url, 'excerpt' => $c->post_excerpt],
            'messages' => $c->messages->whereNotIn('status', ['draft', 'pending_approval'])->values()->map(fn (InboxMessage $m) => [
                'id' => $m->id, 'direction' => $m->direction, 'author_name' => $m->author_name, 'body' => $m->body,
                'status' => $m->status, 'error' => $m->error, 'occurred_at' => $m->occurred_at->toIso8601String(),
            ])->all(),
            'draft' => $draft?->body,
            'pending_draft' => $pending === null ? null : [
                'id' => $pending->id,
                'body' => $pending->body,
                'author_name' => $pending->author_name,
                'occurred_at' => $pending->occurred_at->toIso8601String(),
            ],
            'can_reply' => $replyReason === null,
            'reply_unavailable_reason' => $replyReason,
        ];
    }

    /** @return array<string, mixed> */
    private static function savedReply(InboxSavedReply $r): array
    {
        return [
            'id' => $r->id,
            'title' => $r->title,
            'shortcut' => $r->shortcut,
            'body' => $r->body,
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }
}
