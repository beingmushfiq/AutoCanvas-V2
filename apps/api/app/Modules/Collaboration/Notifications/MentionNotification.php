<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Identity\Application\WebAppUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class MentionNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly ContentItem $item, private readonly string $actorName, private readonly string $excerpt) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, 'content.mentioned');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->actorName} mentioned you on “{$this->item->title}”")
            ->line("{$this->actorName} wrote: “{$this->excerpt}”")
            ->action('Open the post', WebAppUrl::to('content/'.$this->item->id));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_id' => $this->item->workspace_id, 'content_id' => $this->item->id, 'title' => $this->item->title, 'actor_name' => $this->actorName, 'excerpt' => $this->excerpt];
    }

    public function databaseType(object $notifiable): string
    {
        return 'content.mentioned';
    }
}
