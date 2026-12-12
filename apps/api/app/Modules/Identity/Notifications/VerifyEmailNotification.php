<?php

declare(strict_types=1);

namespace App\Modules\Identity\Notifications;

use App\Modules\Identity\Application\WebAppUrl;
use App\Modules\Identity\Domain\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

final class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const TTL_MINUTES = 60;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        // Relative signature: valid whichever host serves the API (direct or via the web proxy).
        $signed = URL::temporarySignedRoute(
            'auth.verification.verify',
            now()->addMinutes(self::TTL_MINUTES),
            ['user' => $notifiable->id, 'hash' => sha1($notifiable->email)],
            absolute: false,
        );
        parse_str((string) parse_url($signed, PHP_URL_QUERY), $query);

        $url = WebAppUrl::to('verify-email', [
            'id' => $notifiable->id,
            'hash' => sha1($notifiable->email),
            'expires' => is_string($query['expires'] ?? null) ? $query['expires'] : '',
            'signature' => is_string($query['signature'] ?? null) ? $query['signature'] : '',
        ]);

        return (new MailMessage)
            ->subject('Verify your AutoCanvas email address')
            ->greeting('Welcome to AutoCanvas')
            ->line('Confirm your email address to finish setting up your account.')
            ->action('Verify email address', $url)
            ->line('This link expires in '.self::TTL_MINUTES.' minutes. If you did not create an account, you can ignore this email.');
    }
}
