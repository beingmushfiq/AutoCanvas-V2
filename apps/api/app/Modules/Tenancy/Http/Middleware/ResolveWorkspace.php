<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\WorkspaceAccess;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Resolves the {workspace} route parameter to the caller's active membership.
 *
 * A workspace the caller does not belong to is indistinguishable from one that does not exist
 * (404). Writes are refused with mfa.required when the workspace demands two-factor and the
 * caller has not set it up; reads stay available so the caller can see what to do.
 */
final class ResolveWorkspace
{
    public function __construct(private readonly WorkspaceAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $request->route('workspace');
        $user = $request->user();

        if (! $workspace instanceof Workspace || ! $user instanceof User) {
            throw new NotFoundHttpException;
        }

        $membership = $this->access->activeMembership($user, $workspace);
        if (! $membership) {
            throw new NotFoundHttpException;
        }

        $context = new WorkspaceContext($workspace, $membership, $user);
        app()->instance(WorkspaceContext::class, $context);
        Context::add('workspace_id', $workspace->id);

        if (! $request->isMethodSafe() && ! $context->mfaSatisfied()) {
            throw new ApiException(
                'mfa.required',
                'Turn on two-factor authentication to make changes in this workspace.',
                403,
            );
        }

        return $next($request);
    }
}
