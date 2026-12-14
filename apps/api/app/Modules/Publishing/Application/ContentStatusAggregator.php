<?php

declare(strict_types=1);

namespace App\Modules\Publishing\Application;

use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentStatus;
use App\Modules\Publishing\Domain\PublishingDestination as D;

/**
 * Derives the item status from its destinations. "Published" only when every destination of the
 * current schedule is reconciled as live (DATA_MODEL.md §7: no global status before that).
 */
final class ContentStatusAggregator
{
    public function refresh(ContentItem $item): void
    {
        if (in_array($item->status, [ContentStatus::DRAFT, ContentStatus::IN_REVIEW, ContentStatus::CHANGES_REQUESTED], true)) {
            return; // a newer version is being worked on; publishing history doesn't change that
        }
        $statuses = $item->destinations()->where('content_version_id', $item->current_version_id)
            ->where('status', '!=', D::CANCELLED)->pluck('status')->all();

        $status = match (true) {
            $statuses === [] => ContentStatus::APPROVED,
            array_intersect($statuses, D::IN_FLIGHT) !== [] => ContentStatus::PUBLISHING,
            in_array(D::SCHEDULED, $statuses, true) => ContentStatus::SCHEDULED,
            array_unique($statuses) === [D::PUBLISHED] => ContentStatus::PUBLISHED,
            in_array(D::PUBLISHED, $statuses, true) => ContentStatus::PARTIALLY_PUBLISHED,
            default => ContentStatus::FAILED,
        };
        $item->forceFill(['status' => $status])->save();
    }
}
