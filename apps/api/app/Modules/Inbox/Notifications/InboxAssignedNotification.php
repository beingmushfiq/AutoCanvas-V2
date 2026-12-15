<?php

declare(strict_types=1);

namespace App\Modules\Inbox\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use App\Modules\Identity\Application\WebAppUrl;
use App\Modules\Inbox\Domain\InboxConversation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class InboxAssignedNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly InboxConversation $conversation, private readonly string $actorName) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, 'inbox.assigned');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->actorName} assigned you a conversation with {$this->conversation->author_name}")
            ->action('Open the inbox', WebAppUrl::to('inbox', ['conversation' => $this->conversation->id]));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_id' => $this->conversation->workspace_id, 'conversation_id' => $this->conversation->id, 'author_name' => $this->conversation->author_name, 'actor_name' => $this->actorName];
    }

    public function databaseType(object $notifiable): string
    {
        return 'inbox.assigned';
    }
}
