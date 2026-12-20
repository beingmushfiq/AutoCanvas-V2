<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Http\Controllers;

use App\Modules\Brands\Domain\Brand;
use App\Modules\Collaboration\Domain\WorkspaceTask;
use App\Modules\Collaboration\Notifications\TaskAssignedNotification;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class TaskController
{
    public function index(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $f = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'done', 'all'])],
            'entity_type' => ['sometimes', 'string', 'max:40'],
            'entity_id' => ['sometimes', 'uuid'],
        ]);
        $status = $f['status'] ?? 'all';
        $tasks = WorkspaceTask::query()
            ->where('workspace_id', $ctx->workspace->id)
            ->with('assignee')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when(isset($f['entity_type']), fn ($q) => $q->where('entity_type', $f['entity_type']))
            ->when(isset($f['entity_id']), fn ($q) => $q->where('entity_id', $f['entity_id']))
            ->orderByRaw("CASE status WHEN 'open' THEN 1 WHEN 'in_progress' THEN 2 ELSE 3 END")
            ->orderBy('due_at')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return new JsonResponse(['data' => $tasks->map(fn (WorkspaceTask $t) => self::serialize($t))->all()]);
    }

    public function store(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:1', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'done'])],
            'priority' => ['sometimes', Rule::in(['low', 'normal', 'high'])],
            'brand_id' => ['nullable', 'uuid'],
            'assigned_to' => ['nullable', 'uuid'],
            'entity_type' => ['nullable', Rule::in(['content', 'inbox_conversation', 'brand'])],
            'entity_id' => ['nullable', 'uuid'],
            'due_at' => ['nullable', 'date'],
        ]);
        $this->validateRelations($ctx->workspace, $data);

        $task = WorkspaceTask::query()->create($data + [
            'workspace_id' => $ctx->workspace->id,
            'created_by' => $ctx->user->id,
        ]);
        $this->notifyAssignee($task, $ctx->user, null);

        return new JsonResponse(['data' => self::serialize($task->load('assignee'))], 201);
    }

    public function update(Request $request, WorkspaceContext $ctx, Workspace $workspace, WorkspaceTask $task): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'min:1', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'done'])],
            'priority' => ['sometimes', Rule::in(['low', 'normal', 'high'])],
            'brand_id' => ['sometimes', 'nullable', 'uuid'],
            'assigned_to' => ['sometimes', 'nullable', 'uuid'],
            'entity_type' => ['sometimes', 'nullable', Rule::in(['content', 'inbox_conversation', 'brand'])],
            'entity_id' => ['sometimes', 'nullable', 'uuid'],
            'due_at' => ['sometimes', 'nullable', 'date'],
        ]);
        $this->validateRelations($workspace, $data);
        $previousAssignee = $task->assigned_to;
        $task->fill($data)->save();
        $this->notifyAssignee($task, $ctx->user, $previousAssignee);

        return new JsonResponse(['data' => self::serialize($task->refresh()->load('assignee'))]);
    }

    public function destroy(Workspace $workspace, WorkspaceTask $task): Response
    {
        $task->delete();

        return response()->noContent();
    }

    /** @param array<string, mixed> $data */
    private function validateRelations(Workspace $workspace, array $data): void
    {
        if (isset($data['brand_id']) && ! Brand::query()->where('workspace_id', $workspace->id)->whereKey($data['brand_id'])->exists()) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['brand_id' => ['Choose a brand in this workspace.']]]);
        }
        if (isset($data['assigned_to']) && ! WorkspaceMembership::query()->where('workspace_id', $workspace->id)->where('status', 'active')->where('user_id', $data['assigned_to'])->exists()) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['assigned_to' => ['Choose an active member of this workspace.']]]);
        }
    }

    private function notifyAssignee(WorkspaceTask $task, User $actor, ?string $previous): void
    {
        if ($task->assigned_to !== null && $task->assigned_to !== $previous && $task->assigned_to !== $actor->id) {
            User::query()->find($task->assigned_to)?->notify(new TaskAssignedNotification($task, $actor->name));
        }
    }

    /** @return array<string, mixed> */
    private static function serialize(WorkspaceTask $t): array
    {
        return [
            'id' => $t->id,
            'title' => $t->title,
            'description' => $t->description,
            'status' => $t->status,
            'priority' => $t->priority,
            'brand_id' => $t->brand_id,
            'assigned_to' => $t->assignee ? ['id' => $t->assignee->id, 'name' => $t->assignee->name] : null,
            'created_by' => $t->created_by,
            'entity_type' => $t->entity_type,
            'entity_id' => $t->entity_id,
            'due_at' => $t->due_at?->toIso8601String(),
            'created_at' => $t->created_at->toIso8601String(),
        ];
    }
}
