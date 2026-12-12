<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class EmailVerificationController
{
    public function verify(Request $request, string $user, string $hash, AuditLog $audit): Response
    {
        $invalid = new ApiException('auth.verification_link_invalid', 'This verification link is invalid or has expired. Request a new one.', 403);

        if (! $request->hasValidSignature(absolute: false)) {
            throw $invalid;
        }
        $account = User::query()->find($user);
        if (! $account || ! hash_equals(sha1($account->email), $hash)) {
            throw $invalid;
        }

        if (! $account->hasVerifiedEmail()) {
            $account->markEmailAsVerified();
            event(new Verified($account));
            $audit->record('user.email_verified', subject: $account, actor: $account);
        }

        return response()->noContent();
    }

    public function resend(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return new JsonResponse(['status' => 'verification_sent', 'message' => 'If your email is unverified, a new link is on its way.'], 202);
    }
}
