<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use App\Modules\Identity\Notifications\ExistingAccountNotice;
use App\Modules\Tenancy\Application\WorkspaceProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Registration that never reveals whether an email is already registered: both paths return
 * the same response, do comparable work (a password hash) and differ only in which email is sent.
 */
final class RegisterUser
{
    public function __construct(
        private readonly WorkspaceProvisioner $workspaces,
        private readonly AuditLog $audit,
    ) {}

    /** @param array{name: string, email: string, password: string, locale?: string|null, timezone?: string|null} $data */
    public function handle(array $data): void
    {
        $email = Str::lower(trim($data['email']));
        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            Hash::make($data['password']); // keep timing comparable with the create path
            $existing->notify(new ExistingAccountNotice);

            return;
        }

        $user = DB::transaction(function () use ($data, $email): User {
            $user = User::query()->create([
                'name' => trim($data['name']),
                'email' => $email,
                'password' => $data['password'],
                'locale' => $data['locale'] ?? 'en',
                'timezone' => $data['timezone'] ?? 'UTC',
            ]);
            $user->preference()->create(['theme_mode' => 'system']);
            $this->workspaces->createPersonal($user);
            $this->audit->record('user.registered', subject: $user, actor: $user);

            return $user;
        });

        $user->sendEmailVerificationNotification();
    }
}
