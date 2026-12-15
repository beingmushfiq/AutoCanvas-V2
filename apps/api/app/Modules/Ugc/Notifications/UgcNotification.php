<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** ugc.update (to a creator) | ugc.submission (to the brand team) | ugc.rights_expiring (to the brand team) */
final class UgcNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $type,
        private readonly string $workspaceId,
        private readonly string $campaignId,
        private readonly string $campaignName,
        private readonly string $message,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, $this->type);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("UGC: {$this->campaignName}")->line($this->message)
            ->action('Open the campaign', rtrim((string) config('app.web_url'), '/')."/ugc-studio/campaigns/{$this->campaignId}");
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_id' => $this->workspaceId, 'campaign_id' => $this->campaignId, 'campaign_name' => $this->campaignName, 'message' => $this->message];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type;
    }
}
