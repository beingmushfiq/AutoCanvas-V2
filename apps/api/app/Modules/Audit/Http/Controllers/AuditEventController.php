<?php

declare(strict_types=1);

namespace App\Modules\Audit\Http\Controllers;

use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\Audit\Http\Resources\AuditEventResource;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AuditEventController
{
    public function index(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $page = AuditEvent::query()
            ->where('workspace_id', $ctx->workspace->id)
            ->with('actor')
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->cursorPaginate(50);

        return new JsonResponse([
            'data' => AuditEventResource::collection($page->items())->resolve($request),
            'meta' => CursorPage::meta($page),
        ]);
    }
}
