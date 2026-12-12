<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Application\RegisterUser;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use Illuminate\Http\JsonResponse;

final class RegisterController
{
    public function __invoke(RegisterRequest $request, RegisterUser $register): JsonResponse
    {
        /** @var array{name: string, email: string, password: string, locale?: string|null, timezone?: string|null} $data */
        $data = $request->validated();
        $register->handle($data);

        return new JsonResponse([
            'status' => 'verification_sent',
            'message' => 'Check your email for a link to verify your address, then sign in.',
        ], 202);
    }
}
