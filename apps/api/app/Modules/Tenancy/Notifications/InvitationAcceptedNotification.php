<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class InvitationAcceptedNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $workspaceId,
        private readonly string $workspaceName,
        private readonly string $memberName,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_id' => $this->workspaceId, 'workspace_name' => $this->workspaceName, 'member_name' => $this->memberName];
    }

    public function databaseType(object $notifiable): string
    {
        return 'workspace.invitation_accepted';
    }
}
