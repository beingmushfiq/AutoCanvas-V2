<?php

declare(strict_types=1);

namespace App\Modules\Growth\Http\Controllers;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Growth\Application\Growth;
use App\Modules\Growth\Application\GrowthMetrics;
use App\Modules\Growth\Domain\GrowthPlan;
use App\Modules\Growth\Domain\GrowthPlanItem;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class GrowthController
{
    public function __construct(private readonly Growth $growth, private readonly GrowthMetrics $metrics, private readonly AuditLog $audit) {}

    public function map(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->growth->map($ctx, $this->brand($request))]);
    }

    public function plans(WorkspaceContext $ctx): JsonResponse
    {
        $plans = GrowthPlan::query()->where('workspace_id', $ctx->workspace->id)->orderByRaw("case status when 'active' then 0 when 'planning' then 1 else 2 end")->orderByDesc('created_at')->get();

        return new JsonResponse(['data' => $plans->map(fn (GrowthPlan $p): array => $this->plan($p) + ['item_count' => GrowthPlanItem::query()->where('plan_id', $p->id)->count()])->all()]);
    }

    public function showPlan(WorkspaceContext $ctx, Workspace $workspace, string $plan): JsonResponse
    {
        $p = $this->find($ctx, $plan);

        return new JsonResponse(['data' => $this->plan($p) + ['items' => $this->growth->items($ctx, $p)]]);
    }

    public function storePlan(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $p = $this->growth->savePlan($ctx, null, $this->planData($request, true));

        return new JsonResponse(['data' => $this->plan($p) + ['items' => []]], 201);
    }

    public function updatePlan(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $plan): JsonResponse
    {
        $p = $this->growth->savePlan($ctx, $this->find($ctx, $plan), $this->planData($request, false));

        return new JsonResponse(['data' => $this->plan($p) + ['items' => $this->growth->items($ctx, $p)]]);
    }

    public function destroyPlan(WorkspaceContext $ctx, Workspace $workspace, string $plan): Response
    {
        $p = $this->find($ctx, $plan);
        $this->audit->record('growth.plan_deleted', $ctx->workspace, $p, ['name' => $p->name], $ctx->user);
        $p->delete();

        return new Response(null, 204);
    }

    public function addItem(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $plan): JsonResponse
    {
        $p = $this->find($ctx, $plan);
        $data = $request->validate(['service' => ['required', 'string'], 'ref_id' => ['required', 'uuid'], 'note' => ['sometimes', 'nullable', 'string', 'max:300']]);
        $this->growth->addItem($ctx, $p, (string) $data['service'], (string) $data['ref_id'], $data['note'] ?? null);

        return new JsonResponse(['data' => $this->plan($p) + ['items' => $this->growth->items($ctx, $p)]], 201);
    }

    public function removeItem(WorkspaceContext $ctx, Workspace $workspace, string $plan, string $item): Response
    {
        $p = $this->find($ctx, $plan);
        GrowthPlanItem::query()->where('plan_id', $p->id)->whereKey($item)->first()?->delete()
            ?? throw new ApiException('not_found', 'Not found.', 404);

        return new Response(null, 204);
    }

    public function candidates(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $service = (string) $request->query('service', '');

        return new JsonResponse(['data' => $this->growth->candidates($ctx, $service, $this->brand($request))]);
    }

    public function assets(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->growth->assets($ctx, $this->brand($request))]);
    }

    public function activity(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $service = $request->query('service');

        return new JsonResponse(['data' => $this->growth->activity($ctx, is_string($service) && $service !== '' ? $service : null, 100, $this->brand($request))]);
    }

    public function costs(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $days = (int) $request->query('days', '30');
        if (! in_array($days, (array) config('growth.metric_periods'), true)) {
            throw new ApiException('validation_failed', 'Choose 7, 30 or 90 days.', 422, ['fields' => ['days' => ['Choose 7, 30 or 90 days.']]]);
        }

        return new JsonResponse(['data' => $this->metrics->costsForPeriod($ctx->workspace->id, $days)]);
    }

    public function metrics(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $days = (int) $request->query('days', '30');
        if (! in_array($days, (array) config('growth.metric_periods'), true)) {
            throw new ApiException('validation_failed', 'Choose 7, 30 or 90 days.', 422, ['fields' => ['days' => ['Choose 7, 30 or 90 days.']]]);
        }

        return new JsonResponse(['data' => ['days' => $days, 'groups' => $this->metrics->metrics($ctx, $days, $this->brand($request))]]);
    }

    public function usage(WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->metrics->usage($ctx)]);
    }

    // --- Helpers ---

    /** @return array<string, mixed> */
    private function plan(GrowthPlan $p): array
    {
        return ['id' => $p->id, 'name' => $p->name, 'brand_id' => $p->brand_id, 'goal' => $p->goal, 'starts_on' => $p->starts_on?->toDateString(), 'ends_on' => $p->ends_on?->toDateString(),
            'status' => $p->status, 'created_at' => $p->created_at->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function planData(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'], 'brand_id' => ['sometimes', 'nullable', 'uuid'], 'goal' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'starts_on' => ['sometimes', 'nullable', 'date'], 'ends_on' => ['sometimes', 'nullable', 'date'], 'status' => ['sometimes', Rule::in(['planning', 'active', 'done'])],
        ]);
    }

    private function find(WorkspaceContext $ctx, string $id): GrowthPlan
    {
        return GrowthPlan::query()->where('workspace_id', $ctx->workspace->id)->whereKey($id)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
    }

    private function brand(Request $request): ?string
    {
        $brand = $request->query('brand');

        return is_string($brand) && preg_match('/^[0-9a-fA-F-]{36}$/', $brand) === 1 ? $brand : null;
    }
}
