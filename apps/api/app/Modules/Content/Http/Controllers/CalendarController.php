<?php

declare(strict_types=1);

namespace App\Modules\Content\Http\Controllers;

use App\Modules\Publishing\Domain\PublishingDestination as D;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final class CalendarController
{
    public function calendar(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $q = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after:from'], 'brand_id' => ['sometimes', 'uuid']]);
        $from = Carbon::parse((string) $q['from'])->utc();
        $to = Carbon::parse((string) $q['to'])->utc();
        if ($from->diffInDays($to) > 62) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['to' => ['Choose a range of at most 62 days.']]]);
        }

        $rows = $this->entries($ctx)
            ->where(fn (Builder $w) => $w->whereBetween('scheduled_at', [$from, $to])->orWhereBetween('published_at', [$from, $to]))
            ->when(isset($q['brand_id']), fn (Builder $w) => $w->whereHas('item', fn (Builder $i) => $i->where('brand_id', $q['brand_id'])))
            ->orderBy('scheduled_at')->limit(1000)->get();

        return new JsonResponse(['data' => $rows->map(fn (D $d) => self::entry($d))->all()]);
    }

    public function overview(WorkspaceContext $ctx): JsonResponse
    {
        $ws = $ctx->workspace;

        return new JsonResponse(['data' => [
            'awaiting_approval' => $ws->contents()->where('status', 'in_review')->count(),
            'failed_destinations' => D::query()->where('workspace_id', $ws->id)->whereIn('status', [D::FAILED, D::NEEDS_REAUTH])
                ->where('updated_at', '>=', now()->subDays(30))->whereHas('item')->count(),
            'unresolved_destinations' => D::query()->where('workspace_id', $ws->id)->where('status', D::UNKNOWN_OUTCOME)->count(),
            'connections_needing_reauthorization' => $ws->connections()->where('status', SocialConnection::NEEDS_REAUTH)->count(),
            // Inbox backlog only for people who handle the inbox.
            'unread_conversations' => $ctx->can('inbox.moderate') ? $ws->inboxConversations()->where('status', 'open')->where('unread', true)->count() : null,
            'upcoming' => $this->entries($ctx)->where('status', D::SCHEDULED)->where('scheduled_at', '>=', now())
                ->orderBy('scheduled_at')->limit(5)->get()->map(fn (D $d) => self::entry($d))->all(),
        ]]);
    }

    /** @return Builder<D> */
    private function entries(WorkspaceContext $ctx): Builder
    {
        return D::query()->where('workspace_id', $ctx->workspace->id)->where('status', '!=', D::CANCELLED)
            ->whereHas('item')->with(['item', 'account']);
    }

    /** @return array<string, mixed> */
    private static function entry(D $d): array
    {
        return [
            'destination_id' => $d->id,
            'content_id' => $d->content_item_id,
            'title' => $d->item->title,
            'brand_id' => $d->item->brand_id,
            'account_name' => $d->account->display_name,
            'provider' => $d->account->provider_key,
            'status' => $d->status,
            'scheduled_at' => $d->scheduled_at->toIso8601String(),
            'published_at' => $d->published_at?->toIso8601String(),
        ];
    }
}
