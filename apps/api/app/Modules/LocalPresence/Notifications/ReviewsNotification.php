<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** reviews.update: new reviews, replies waiting for approval and moderation results. */
final class ReviewsNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $workspaceId, private readonly string $message, private readonly ?string $reviewId = null) {}

    /** Notifies active members holding a permission, optionally skipping the person who acted. */
    public static function members(string $workspaceId, string $permission, string $message, ?string $reviewId = null, ?string $exceptUserId = null): void
    {
        WorkspaceMembership::query()->with('user')->where('workspace_id', $workspaceId)->where('status', MembershipStatus::Active)->get()
            ->filter(fn (WorkspaceMembership $m): bool => $m->user_id !== $exceptUserId && in_array($permission, $m->permissionKeys(), true))
            ->each(fn (WorkspaceMembership $m) => $m->user->notify(new self($workspaceId, $message, $reviewId)));
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, 'reviews.update');
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Reviews update')->line($this->message)
            ->action('Open reviews', rtrim((string) config('app.web_url'), '/').'/reviews'.($this->reviewId ? "?review={$this->reviewId}" : ''));
    }

    /** @return array<string, string|null> */
    public function toArray(object $notifiable): array
    {
        return ['workspace_id' => $this->workspaceId, 'message' => $this->message, 'review_id' => $this->reviewId];
    }

    public function databaseType(object $notifiable): string
    {
        return 'reviews.update';
    }
}
