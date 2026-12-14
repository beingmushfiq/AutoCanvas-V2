<?php

declare(strict_types=1);

namespace App\Modules\Content\Notifications;

use App\Modules\Content\Domain\ContentItem;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** content.review_requested | content.approved | content.changes_requested | publishing.failed */
final class ContentReviewNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $type, private readonly ContentItem $item, private readonly string $actorName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_id' => $this->item->workspace_id, 'content_id' => $this->item->id, 'title' => $this->item->title, 'actor_name' => $this->actorName];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type;
    }
}
