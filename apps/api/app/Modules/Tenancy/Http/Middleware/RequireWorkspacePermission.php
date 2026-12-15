<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Closure;
use Illuminate\Http\Request;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

/** Usage: ->middleware('permission:team.manage'). Must run after ResolveWorkspace. */
final class RequireWorkspacePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! app()->bound(WorkspaceContext::class)) {
            throw new LogicException('permission middleware requires the workspace middleware first.');
        }

        $ctx = app(WorkspaceContext::class);
        $allowed = array_filter(explode('|', $permission), fn (string $p): bool => $ctx->can($p));
        if ($allowed === []) {
            throw new ApiException(
                'permission.denied',
                'You do not have permission to perform this action.',
                403,
                ['permission' => $permission],
            );
        }

        return $next($request);
    }
}
