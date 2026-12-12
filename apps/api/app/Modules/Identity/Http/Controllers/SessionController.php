<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Application\SessionManager;
use App\Modules\Identity\Domain\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class SessionController
{
    public function __construct(private readonly SessionManager $sessions) {}

    public function index(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->sessions->list($this->user($request), $request->session()->getId())]);
    }

    public function destroy(Request $request, string $session): Response
    {
        $this->sessions->revoke($this->user($request), $session, $request->session()->getId());

        return response()->noContent();
    }

    public function destroyOthers(Request $request): Response
    {
        $this->sessions->revokeOthers($this->user($request), $request->session()->getId());

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
