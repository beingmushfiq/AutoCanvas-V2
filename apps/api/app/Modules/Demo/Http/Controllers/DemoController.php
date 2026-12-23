<?php

declare(strict_types=1);

namespace App\Modules\Demo\Http\Controllers;

use App\Modules\Demo\Application\DemoChallenge;
use App\Modules\Demo\Application\DemoSandboxes;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The live demo (D-235): the bot check, one-click sandboxes, and the in-demo checklist. */
final class DemoController
{
    public function challenge(DemoChallenge $challenge): JsonResponse
    {
        return new JsonResponse(['data' => $challenge->issue()]);
    }

    public function store(Request $request, DemoChallenge $challenge, DemoSandboxes $sandboxes): JsonResponse
    {
        // Never swap a real person's session for a demo one.
        if ($request->user() !== null) {
            throw new ApiException('demo.signed_in', 'You\'re already signed in. Sign out to try the demo.', 409);
        }
        /** @var array{locale?: string|null, turnstile_token?: string|null, challenge?: string|null, solution?: string|null} $data */
        $data = $request->validate([
            'locale' => ['sometimes', 'nullable', 'in:en,bn'],
            'turnstile_token' => ['sometimes', 'nullable', 'string', 'max:4096'],
            'challenge' => ['sometimes', 'nullable', 'string', 'max:300'],
            'solution' => ['sometimes', 'nullable', 'string', 'max:32'],
        ]);
        $ip = (string) $request->ip();
        $challenge->verify($data, $ip);
        $sandbox = $sandboxes->create($ip, (string) ($data['locale'] ?? 'en'));

        Auth::guard('web')->login($sandbox->user);
        $request->session()->regenerate();

        return new JsonResponse(['data' => [
            'workspace_id' => $sandbox->workspace_id,
            'expires_at' => $sandbox->expires_at->toIso8601String(),
        ]], 201);
    }

    public function progress(WorkspaceContext $ctx, DemoSandboxes $sandboxes): JsonResponse
    {
        return new JsonResponse(['data' => $sandboxes->progress($ctx->workspace)]);
    }
}
