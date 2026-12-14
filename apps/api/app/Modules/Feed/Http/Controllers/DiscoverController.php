<?php

declare(strict_types=1);

namespace App\Modules\Feed\Http\Controllers;

use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Tenancy\Application\WorkspaceContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Topics observed in what this workspace's sources collected. A sample, never a census. */
final class DiscoverController
{
    private const MAX_ITEMS = 2000;

    public function topics(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $days = (int) ($request->validate(['days' => ['sometimes', Rule::in(['7', '30', 7, 30])]])['days'] ?? 7);
        $items = FeedItem::query()->where('workspace_id', $ctx->workspace->id)->where('sort_at', '>=', now()->subDays($days))
            ->orderByDesc('sort_at')->limit(self::MAX_ITEMS)->get(['id', 'feed_source_id', 'topics']);

        $counts = [];
        foreach ($items as $item) {
            foreach ($item->topics as $topic) {
                $counts[$topic]['items'] = ($counts[$topic]['items'] ?? 0) + 1;
                $counts[$topic]['sources'][$item->feed_source_id] = true;
            }
        }
        uasort($counts, fn ($a, $b) => $b['items'] <=> $a['items']);

        return new JsonResponse([
            'data' => collect($counts)->take(24)->map(fn ($c, $topic) => ['topic' => (string) $topic, 'items' => $c['items'], 'sources' => count($c['sources'])])->values()->all(),
            'meta' => [
                'days' => $days,
                'items_examined' => $items->count(),
                'sources' => $items->pluck('feed_source_id')->unique()->count(),
                'truncated' => $items->count() >= self::MAX_ITEMS,
            ],
        ]);
    }
}
