<?php

declare(strict_types=1);

namespace App\Modules\Content\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Identity\Application\WebAppUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** content.review_requested | content.approved | content.changes_requested | publishing.failed */
final class ContentReviewNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $type, private readonly ContentItem $item, private readonly string $actorName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, $this->type);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = match ($this->type) {
            'content.review_requested' => "{$this->actorName} asked you to review “{$this->item->title}”",
            'content.approved' => "“{$this->item->title}” was approved",
            'content.changes_requested' => "Changes requested on “{$this->item->title}”",
            default => "Publishing “{$this->item->title}” failed",
        };

        return (new MailMessage)->subject($subject)->line($subject.'.')->action('Open the post', WebAppUrl::to('content/'.$this->item->id));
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
