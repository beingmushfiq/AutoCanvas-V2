<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

final class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(private readonly AuditLog $audit) {}

    /** @param array<string, string> $input */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, ['password' => $this->passwordRules()])->validate();

        DB::transaction(function () use ($user, $input): void {
            $user->forceFill(['password' => $input['password'], 'remember_token' => Str::random(60)])->save();
            // Whoever had the old password must not stay signed in anywhere.
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $this->audit->record('user.password_reset', subject: $user, actor: $user);
        });
    }
}
