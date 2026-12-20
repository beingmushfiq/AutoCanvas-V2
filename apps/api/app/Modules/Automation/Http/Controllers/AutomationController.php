<?php

declare(strict_types=1);

namespace App\Modules\Automation\Http\Controllers;

use App\Modules\Automation\Application\AutomationEvents;
use App\Modules\Automation\Application\AutomationService;
use App\Modules\Automation\Application\Catalog;
use App\Modules\Automation\Application\Recipes;
use App\Modules\Automation\Application\RunExecutor;
use App\Modules\Automation\Domain\Workflow;
use App\Modules\Automation\Domain\WorkflowRun;
use App\Modules\Automation\Domain\WorkflowStep;
use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

final class AutomationController
{
    public function __construct(private readonly AutomationService $automation, private readonly RunExecutor $executor) {}

    public function catalog(): JsonResponse
    {
        return new JsonResponse(['data' => Catalog::describe() + [
            'recipes' => collect(Recipes::all())->map(fn (array $r, string $k) => ['key' => $k, 'name' => $r['name'], 'description' => $r['description'], 'definition' => $r['definition']])->values()->all(),
        ]]);
    }

    public function overview(WorkspaceContext $ctx): JsonResponse
    {
        $ws = $ctx->workspace;

        return new JsonResponse(['data' => [
            'emergency_stop' => $ws->automation_paused_at?->toIso8601String(),
            'paused_accounts' => SocialAccount::query()->where('workspace_id', $ws->id)->whereNotNull('automation_paused_at')->pluck('id')->all(),
            'workflows' => $ws->workflows()->with('currentVersion')->orderBy('name')->get()->map(fn (Workflow $w) => $this->workflow($w))->all(),
            'waiting_approvals' => WorkflowStep::query()->where('workspace_id', $ws->id)->where('status', 'waiting_approval')->count(),
        ]]);
    }

    public function store(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'recipe' => ['sometimes', 'nullable', 'string', 'max:60'],
            'definition' => ['required_without:recipe', 'array'],
        ]);
        $recipe = isset($data['recipe']) ? (Recipes::all()[(string) $data['recipe']] ?? throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['recipe' => ['Unknown recipe.']]])) : null;
        /** @var array<string, mixed> $definition */
        $definition = $data['definition'] ?? $recipe['definition'] ?? [];
        $workflow = $this->automation->create($ctx, (string) $data['name'], $definition, isset($data['recipe']) ? (string) $data['recipe'] : null);

        return new JsonResponse(['data' => $this->workflow($workflow->load('currentVersion'))], 201);
    }

    public function show(Workspace $workspace, Workflow $workflow): JsonResponse
    {
        return new JsonResponse(['data' => $this->workflow($workflow->load('currentVersion'))]);
    }

    public function update(Request $request, WorkspaceContext $ctx, Workspace $workspace, Workflow $workflow): JsonResponse
    {
        $data = $request->validate(['name' => ['sometimes', 'string', 'min:1', 'max:120'], 'definition' => ['sometimes', 'array']]);
        /** @var array<string, mixed>|null $definition */
        $definition = $data['definition'] ?? null;
        $workflow = $this->automation->update($ctx, $workflow, isset($data['name']) ? (string) $data['name'] : null, $definition);

        return new JsonResponse(['data' => $this->workflow($workflow->load('currentVersion'))]);
    }

    public function activate(Request $request, WorkspaceContext $ctx, Workspace $workspace, Workflow $workflow): JsonResponse
    {
        $mode = (string) $request->validate(['mode' => ['required', 'string']])['mode'];

        return new JsonResponse(['data' => $this->workflow($this->automation->activate($ctx, $workflow, $mode)->load('currentVersion'))]);
    }

    public function pause(WorkspaceContext $ctx, Workspace $workspace, Workflow $workflow): JsonResponse
    {
        return new JsonResponse(['data' => $this->workflow($this->automation->pause($ctx, $workflow)->load('currentVersion'))]);
    }

    public function destroy(Workspace $workspace, Workflow $workflow): Response
    {
        $workflow->delete();

        return response()->noContent();
    }

    public function run(WorkspaceContext $ctx, Workspace $workspace, Workflow $workflow): JsonResponse
    {
        return new JsonResponse(['data' => $this->runSummary($this->automation->runNow($ctx, $workflow))], 202);
    }

    public function dryRun(WorkspaceContext $ctx, Workspace $workspace, Workflow $workflow): JsonResponse
    {
        return new JsonResponse(['data' => $this->runDetail($this->automation->dryRun($ctx, $workflow))]);
    }

    public function runs(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $f = $request->validate(['workflow_id' => ['sometimes', 'uuid']]);
        $runs = WorkflowRun::query()->where('workspace_id', $ctx->workspace->id)->with('workflow')
            ->when(isset($f['workflow_id']), fn ($q) => $q->where('workflow_id', $f['workflow_id']))
            ->latest()->orderByDesc('id')->limit(50)->get();

        return new JsonResponse(['data' => $runs->map(fn (WorkflowRun $r) => $this->runSummary($r))->all()]);
    }

    public function showRun(Workspace $workspace, WorkflowRun $workflowRun): JsonResponse
    {
        return new JsonResponse(['data' => $this->runDetail($workflowRun)]);
    }

    /** Steps waiting for a person, that this person is allowed to decide. */
    public function approvals(WorkspaceContext $ctx): JsonResponse
    {
        $steps = WorkflowStep::query()->where('workspace_id', $ctx->workspace->id)->where('status', 'waiting_approval')
            ->with('run.workflow')->latest()->limit(50)->get()
            ->filter(fn (WorkflowStep $s) => array_all(Catalog::ACTIONS[$s->action]['permission'], fn (string $p) => $ctx->can($p)));

        return new JsonResponse(['data' => $steps->values()->map(fn (WorkflowStep $s) => $this->step($s) + [
            'run_id' => $s->workflow_run_id, 'workflow' => ['id' => $s->run->workflow_id, 'name' => $s->run->workflow->name],
            'event' => $s->run->event, 'preview' => $this->preview($s),
        ])->all()]);
    }

    public function approve(WorkspaceContext $ctx, Workspace $workspace, WorkflowStep $workflowStep): JsonResponse
    {
        $this->authorizeDecision($ctx, $workflowStep);
        $this->executor->approve($workflowStep, $ctx->user);

        return new JsonResponse(['data' => $this->runDetail($workflowStep->run->refresh())]);
    }

    public function reject(WorkspaceContext $ctx, Workspace $workspace, WorkflowStep $workflowStep): JsonResponse
    {
        $this->authorizeDecision($ctx, $workflowStep);
        $this->executor->reject($workflowStep, $ctx->user);

        return new JsonResponse(['data' => $this->runDetail($workflowStep->run->refresh())]);
    }

    public function emergencyStop(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $this->automation->setEmergencyStop($ctx, (bool) $request->validate(['stopped' => ['required', 'boolean']])['stopped']);

        return $this->overview($ctx);
    }

    public function pauseAccount(Request $request, WorkspaceContext $ctx, Workspace $workspace, SocialAccount $socialAccount): JsonResponse
    {
        $this->automation->setAccountPaused($ctx, $socialAccount, (bool) $request->validate(['paused' => ['required', 'boolean']])['paused']);

        return $this->overview($ctx);
    }

    public function rotateWebhookSecret(Workspace $workspace, Workflow $workflow, SecretVault $vault): JsonResponse
    {
        $secret = 'whsec_'.Str::random(32);
        $workflow->forceFill(['webhook_secret_encrypted' => $vault->encrypt($secret)])->save();

        return new JsonResponse(['data' => [
            'secret' => $secret,
            'webhook_url' => url("/api/v1/automation/webhooks/{$workflow->id}"),
        ]]);
    }

    /** Public HMAC-SHA256 verified trigger for webhook.received workflows. */
    public function webhook(Request $request, string $workflowId, SecretVault $vault, AutomationEvents $events): JsonResponse
    {
        $workflow = Workflow::query()->whereKey($workflowId)->with('currentVersion')->first();
        if ($workflow === null || $workflow->status !== 'active' || $workflow->webhook_secret_encrypted === null) {
            throw new ApiException('not_found', 'Not found.', 404);
        }
        $secret = $vault->decrypt($workflow->webhook_secret_encrypted);
        $raw = (string) $request->getContent();
        $sig = (string) $request->header('X-AutoCanvas-Signature', '');
        $expected = hash_hmac('sha256', $raw, $secret);
        if ($sig === '' || ! hash_equals($expected, $sig)) {
            return new JsonResponse(['error' => ['code' => 'webhook.invalid_signature', 'message' => 'Invalid webhook signature.']], 401);
        }
        $payload = json_decode($raw, true);
        if (! is_array($payload)) {
            $payload = [];
        }
        $eventKey = (string) ($request->header('X-Webhook-Id') ?: hash('sha256', $raw));
        // Untrusted webhook payload is stripped to plain text title/text fields only.
        $events->start($workflow, 'webhook.received', 'webhook:'.$eventKey, [
            'title' => mb_substr(strip_tags((string) ($payload['title'] ?? 'Webhook event')), 0, 200),
            'text' => mb_substr(strip_tags((string) ($payload['text'] ?? '')), 0, 2000),
        ], false);

        return new JsonResponse(['accepted' => true], 202);
    }

    private function authorizeDecision(WorkspaceContext $ctx, WorkflowStep $step): void
    {
        $missing = array_values(array_filter(Catalog::ACTIONS[$step->action]['permission'], fn (string $p) => ! $ctx->can($p)));
        if ($missing !== []) {
            throw new ApiException('forbidden', 'You don\'t have permission to decide on this step.', 403, ['permission' => $missing[0]]);
        }
    }

    /** @return array<string, mixed> */
    private function preview(WorkflowStep $s): array
    {
        if ($s->action !== 'send_reply') {
            return [];
        }
        $draft = WorkflowStep::query()->where('workflow_run_id', $s->workflow_run_id)->where('action', 'draft_reply')->where('position', '<', $s->position)->orderByDesc('position')->value('output');
        $draft = is_string($draft) ? json_decode($draft, true) : $draft;

        return ['reply' => $draft['text'] ?? null, 'issues' => $draft['issues'] ?? [], 'comment' => $s->run->event['text'] ?? null];
    }

    /** @return array<string, mixed> */
    private function workflow(Workflow $w): array
    {
        $last = $w->runs()->where('dry_run', false)->latest()->first();

        return [
            'id' => $w->id, 'name' => $w->name, 'recipe' => $w->recipe, 'status' => $w->status, 'mode' => $w->mode,
            'version' => $w->currentVersion?->version, 'definition' => $w->currentVersion?->definition,
            'activated_by' => $w->activated_by, 'activated_at' => $w->activated_at?->toIso8601String(),
            'next_run_at' => $w->next_run_at?->toIso8601String(),
            'last_run' => $last === null ? null : ['id' => $last->id, 'status' => $last->status, 'summary' => $last->summary, 'created_at' => $last->created_at->toIso8601String()],
            'created_at' => $w->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function runSummary(WorkflowRun $r): array
    {
        return [
            'id' => $r->id, 'workflow' => ['id' => $r->workflow_id, 'name' => $r->workflow->name], 'trigger' => $r->trigger_type,
            'dry_run' => $r->dry_run, 'status' => $r->status, 'summary' => $r->summary, 'event' => $r->event,
            'resume_at' => $r->resume_at?->toIso8601String(), 'created_at' => $r->created_at->toIso8601String(), 'finished_at' => $r->finished_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function runDetail(WorkflowRun $r): array
    {
        $r->load(['workflow', 'version']);

        return $this->runSummary($r) + ['version' => $r->version->version, 'steps' => $r->steps()->with('approver')->get()->map(fn (WorkflowStep $s) => $this->step($s))->all()];
    }

    /** @return array<string, mixed> */
    private function step(WorkflowStep $s): array
    {
        return [
            'id' => $s->id, 'position' => $s->position, 'action' => $s->action, 'label' => Catalog::ACTIONS[$s->action]['label'],
            'external' => Catalog::ACTIONS[$s->action]['external'], 'status' => $s->status, 'decision' => $s->decision,
            'output' => $s->output, 'error' => $s->error, 'credits' => $s->credits, 'approved_by' => $s->approver?->name,
            'finished_at' => $s->finished_at?->toIso8601String(),
        ];
    }
}
