<?php

declare(strict_types=1);

namespace App\Modules\Billing\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent once per calendar month when a workspace's AI credit balance drops below its alert threshold. */
final class LowCreditsNotification extends Notification
{
    public function __construct(
        public readonly Workspace $workspace,
        public readonly int $balance,
        public readonly int $threshold,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, 'billing.low_credits');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'billing.low_credits',
            'title' => 'AI credits running low',
            'body' => "{$this->workspace->name} has {$this->balance} AI credits left (alert threshold: {$this->threshold}).",
            'workspace_id' => $this->workspace->id,
            'link' => '/settings?tab=ai',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.web_url'), '/').'/settings?tab=ai';

        return (new MailMessage)
            ->subject("AI credits running low in {$this->workspace->name}")
            ->line("{$this->workspace->name} has {$this->balance} AI credits left, below your alert threshold of {$this->threshold}.")
            ->line('Top up credits or upgrade your plan to avoid interrupting AI generations.')
            ->action('Open AI settings', $url);
    }
}
