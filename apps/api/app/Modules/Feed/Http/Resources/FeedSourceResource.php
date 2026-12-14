<?php

declare(strict_types=1);

namespace App\Modules\Feed\Http\Resources;

use App\Modules\Feed\Domain\FeedSource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FeedSource */
final class FeedSourceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'title' => $this->title,
            'url' => $this->url,
            'site_url' => $this->site_url,
            'brand_id' => $this->brand_id,
            'social_account_id' => $this->social_account_id,
            'provider' => $this->kind === FeedSource::CONNECTED ? ($this->account->provider_key ?? 'unknown') : 'rss',
            'status' => $this->status,
            'freshness' => $this->freshness(),
            'last_success_at' => $this->last_success_at?->toIso8601String(),
            'next_fetch_at' => $this->next_fetch_at?->toIso8601String(),
            'last_error' => $this->last_error,
            'items_collected' => $this->items_collected,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
