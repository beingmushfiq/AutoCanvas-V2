<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** billing.payment_failed (failed payments and suspension) */
final class BillingNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $type,
        private readonly string $workspaceId,
        private readonly string $workspaceName,
        private readonly string $message,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, $this->type);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("Billing for {$this->workspaceName} needs attention")->line($this->message)
            ->action('Open billing', rtrim((string) config('app.web_url'), '/').'/billing');
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_id' => $this->workspaceId, 'workspace_name' => $this->workspaceName, 'message' => $this->message];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type;
    }
}
