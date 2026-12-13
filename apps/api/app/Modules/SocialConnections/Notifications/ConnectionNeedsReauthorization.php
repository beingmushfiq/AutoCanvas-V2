<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class ConnectionNeedsReauthorization extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $workspaceId,
        private readonly string $connectionId,
        private readonly string $connectionName,
        private readonly string $workspaceName,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'workspace_id' => $this->workspaceId,
            'workspace_name' => $this->workspaceName,
            'connection_id' => $this->connectionId,
            'connection_name' => $this->connectionName,
        ];
    }

    public function databaseType(object $notifiable): string
    {
        return 'connection.needs_reauthorization';
    }
}
