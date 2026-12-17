<?php

declare(strict_types=1);

namespace App\Modules\Website\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** website.update: pages to review, review outcomes, form submissions, failed releases and site health. */
final class WebsiteNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $workspaceId, private readonly string $projectId, private readonly string $message, private readonly string $tab = 'pages') {}

    /** Notifies active members holding a permission, optionally skipping the person who acted. */
    public static function members(string $workspaceId, string $permission, string $projectId, string $message, string $tab, ?string $exceptUserId = null): void
    {
        WorkspaceMembership::query()->with('user')->where('workspace_id', $workspaceId)->where('status', MembershipStatus::Active)->get()
            ->filter(fn (WorkspaceMembership $m): bool => $m->user_id !== $exceptUserId && in_array($permission, $m->permissionKeys(), true))
            ->each(fn (WorkspaceMembership $m) => $m->user->notify(new self($workspaceId, $projectId, $message, $tab)));
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, 'website.update');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Website update')->line($this->message)
            ->action('Open the site', rtrim((string) config('app.web_url'), '/')."/websites/{$this->projectId}?tab={$this->tab}");
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_id' => $this->workspaceId, 'project_id' => $this->projectId, 'message' => $this->message, 'tab' => $this->tab];
    }

    public function databaseType(object $notifiable): string
    {
        return 'website.update';
    }
}
