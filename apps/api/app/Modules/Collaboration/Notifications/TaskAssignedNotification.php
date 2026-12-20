<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Notifications;

use App\Modules\Collaboration\Application\NotificationPreferences;
use App\Modules\Collaboration\Domain\WorkspaceTask;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class TaskAssignedNotification extends Notification
{
    public function __construct(
        public readonly WorkspaceTask $task,
        public readonly string $assignedBy,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return app(NotificationPreferences::class)->channels($notifiable, 'task.assigned');
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'task.assigned',
            'title' => 'New task assigned',
            'body' => "{$this->assignedBy} assigned you: {$this->task->title}",
            'workspace_id' => $this->task->workspace_id,
            'link' => '/team?tab=tasks',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = rtrim((string) config('app.web_url'), '/').'/team?tab=tasks';

        return (new MailMessage)
            ->subject("Task assigned: {$this->task->title}")
            ->line("{$this->assignedBy} assigned you a task: {$this->task->title}")
            ->action('View tasks', $url);
    }
}
