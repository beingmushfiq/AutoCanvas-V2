<?php

declare(strict_types=1);

namespace App\Modules\Automation\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use App\Modules\Identity\Application\WebAppUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** automation.approval_needed | automation.message */
final class AutomationNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $type,
        private readonly string $workspaceId,
        private readonly string $workflowId,
        private readonly string $workflowName,
        private readonly string $message,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, $this->type);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("“{$this->workflowName}” needs your decision")->line($this->message)
            ->action('Open approvals', WebAppUrl::to('automation', ['tab' => 'approvals']));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_id' => $this->workspaceId, 'workflow_id' => $this->workflowId, 'workflow_name' => $this->workflowName, 'message' => $this->message];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type;
    }
}
