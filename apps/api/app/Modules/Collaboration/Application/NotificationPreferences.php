<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Application;

use App\Modules\Collaboration\Domain\NotificationPreference;
use App\Modules\Identity\Domain\User;

/**
 * Per-person choice of in-app and email delivery for each notification type (E09-03).
 * Security notices (sign-in, invitations, verification) are not configurable.
 */
final class NotificationPreferences
{
    /** type => [in_app, email] defaults */
    public const TYPES = [
        'content.review_requested' => [true, true],
        'content.mentioned' => [true, true],
        'task.assigned' => [true, true],
        'content.changes_requested' => [true, true],
        'content.approved' => [true, false],
        'publishing.failed' => [true, true],
        'inbox.assigned' => [true, true],
        'automation.approval_needed' => [true, true],
        'billing.payment_failed' => [true, true],
        'billing.low_credits' => [true, true],
        'ugc.update' => [true, true],
        'ugc.submission' => [true, false],
        'ugc.rights_expiring' => [true, true],
        'whatsapp.handoff' => [true, true],
        'website.update' => [true, true],
        'reviews.update' => [true, true],
    ];

    /** @return list<string> Laravel notification channels */
    public function channels(object $notifiable, string $type): array
    {
        if (! $notifiable instanceof User || ! isset(self::TYPES[$type])) {
            return ['database'];
        }
        [$inApp, $email] = $this->for($notifiable)[$type];

        return array_values(array_filter([$inApp ? 'database' : null, $email ? 'mail' : null]));
    }

    /** @return array<string, array{0: bool, 1: bool}> */
    public function for(User $user): array
    {
        $saved = NotificationPreference::query()->where('user_id', $user->id)->get()->keyBy('type');
        $out = [];
        foreach (self::TYPES as $type => $default) {
            $row = $saved->get($type);
            $out[$type] = $row ? [$row->in_app, $row->email] : $default;
        }

        return $out;
    }

    /** @param array<string, array{in_app: bool, email: bool}> $choices */
    public function save(User $user, array $choices): void
    {
        foreach ($choices as $type => $c) {
            if (isset(self::TYPES[$type])) {
                NotificationPreference::query()->updateOrCreate(['user_id' => $user->id, 'type' => $type], ['in_app' => $c['in_app'], 'email' => $c['email']]);
            }
        }
    }
}
