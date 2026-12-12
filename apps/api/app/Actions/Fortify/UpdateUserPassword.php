<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

final class UpdateUserPassword implements UpdatesUserPasswords
{
    use PasswordValidationRules;

    public function __construct(private readonly AuditLog $audit) {}

    /** @param array<string, string> $input */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => $this->passwordRules(),
        ], [
            'current_password.current_password' => 'The current password is incorrect.',
        ])->validate();

        DB::transaction(function () use ($user, $input): void {
            $user->forceFill(['password' => $input['password'], 'remember_token' => Str::random(60)])->save();
            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', session()->getId())->delete();
            $this->audit->record('user.password_changed', subject: $user, actor: $user);
        });
    }
}
