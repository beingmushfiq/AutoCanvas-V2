<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** whatsapp.handoff: a conversation needs a person (hand-off or assignment). */
final class WhatsAppNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $workspaceId, private readonly string $conversationId, private readonly string $message) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, 'whatsapp.handoff');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('A WhatsApp conversation needs you')->line($this->message)
            ->action('Open the conversation', rtrim((string) config('app.web_url'), '/')."/whatsapp?conversation={$this->conversationId}");
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_id' => $this->workspaceId, 'conversation_id' => $this->conversationId, 'message' => $this->message];
    }

    public function databaseType(object $notifiable): string
    {
        return 'whatsapp.handoff';
    }
}
