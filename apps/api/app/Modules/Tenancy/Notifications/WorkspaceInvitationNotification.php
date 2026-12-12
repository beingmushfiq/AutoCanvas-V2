<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Notifications;

use App\Modules\Identity\Application\WebAppUrl;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\InvitationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class WorkspaceInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $workspaceName,
        private readonly string $inviterName,
        private readonly string $roleName,
        private readonly string $token,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        // Existing users also see it in the app; the token itself is only ever emailed.
        return $notifiable instanceof User ? ['mail', 'database'] : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->inviterName} invited you to {$this->workspaceName} on AutoCanvas")
            ->line("{$this->inviterName} invited you to join the {$this->workspaceName} workspace as {$this->roleName}.")
            ->action('Accept invitation', WebAppUrl::to('invitations/accept', ['token' => $this->token]))
            ->line('This invitation expires in '.InvitationService::TTL_DAYS.' days.');
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_name' => $this->workspaceName, 'inviter_name' => $this->inviterName, 'role_name' => $this->roleName];
    }

    public function databaseType(object $notifiable): string
    {
        return 'workspace.invited';
    }
}
