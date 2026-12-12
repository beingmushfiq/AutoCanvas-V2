<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use App\Modules\Identity\Application\WebAppUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent instead of a verification email when someone registers with an existing address. */
final class ExistingAccountNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Someone tried to create an AutoCanvas account with your email')
            ->line('Someone tried to register a new AutoCanvas account using this email address, which already has an account.')
            ->line('If it was you, sign in instead. If you forgot your password, you can reset it.')
            ->action('Sign in', WebAppUrl::to('sign-in'))
            ->line('If it was not you, no action is needed. Your account has not changed.');
    }
}
