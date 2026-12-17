<?php

declare(strict_types=1);

namespace App\Shared\Http\Controllers;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Privacy\PersonalDataRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Data access and erasure for personal data held about third parties (DEVELOPMENT_PLAN Stage 12).
 *
 * Everything here is scoped to the caller's workspace by `workspace_id`; a record from another
 * tenant is simply not found. The export decrypts stored personal data so a subject-access
 * request can be fulfilled; every erasure is written to the audit log.
 */
final class PrivacyController
{
    public function __construct(private readonly AuditLog $audit) {}

    /** A full dump of every personal-data record held for the workspace. */
    public function export(WorkspaceContext $ctx): JsonResponse
    {
        $records = [];
        $counts = [];

        foreach (PersonalDataRegistry::MODELS as $slug => $model) {
            $rows = $model::query()->where('workspace_id', $ctx->workspace->id)->get();
            // attributesToArray() applies casts, so encrypted columns are decrypted for the export.
            $records[$slug] = $rows->map(static fn (Model $row): array => $row->attributesToArray())->all();
            $counts[$slug] = $rows->count();
        }

        $this->audit->record('privacy.exported', $ctx->workspace, null, ['counts' => $counts]);

        return new JsonResponse([
            'data' => [
                'workspace_id' => $ctx->workspace->id,
                'generated_at' => now()->toIso8601String(),
                'counts' => $counts,
                'records' => $records,
            ],
        ], headers: ['Cache-Control' => 'no-store, private']);
    }

    /** Erase one personal-data record. Dependent rows cascade or detach per the schema. */
    public function destroy(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        // Read route parameters explicitly: method injection resolves WorkspaceContext from the
        // container, which shifts positional route-parameter binding.
        $type = (string) $request->route('type');
        $record = (string) $request->route('record');

        $model = PersonalDataRegistry::modelFor($type);
        if ($model === null) {
            abort(404);
        }

        $row = $model::query()->where('workspace_id', $ctx->workspace->id)->findOrFail($record);
        $row->delete();

        $this->audit->record('privacy.record_erased', $ctx->workspace, $row, ['type' => $type]);

        return new JsonResponse([
            'data' => ['type' => $type, 'id' => $record, 'erased' => true],
        ]);
    }
}
