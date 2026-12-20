<?php

declare(strict_types=1);

namespace App\Modules\Automation\Application;

use App\Modules\Automation\Domain\Workflow;
use App\Modules\Automation\Domain\WorkflowRun;
use App\Modules\Automation\Domain\WorkflowStep;
use App\Modules\Automation\Jobs\ExecuteRun;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns events into runs. The same event never starts the same workflow twice (unique event key),
 * so duplicate or out-of-order deliveries can't repeat side effects.
 */
final class AutomationEvents
{
    /** Fields an event may carry; everything else is dropped. Values are data, never instructions. */
    private const FIELDS = ['conversation_id', 'message_id', 'account_id', 'brand_id', 'text', 'content_id', 'destination_id', 'title', 'feed_item_id', 'url', 'project_id', 'release_id', 'form_id', 'location_id', 'review_id', 'service'];

    /**
     * @param  array<string, mixed>  $payload
     * @param  \DateTimeInterface|null  $occurredAt  events from before a workflow was activated (backfills) never trigger it
     */
    public function emit(string $type, string $workspaceId, string $eventKey, array $payload, ?\DateTimeInterface $occurredAt = null): void
    {
        $workspace = Workspace::query()->find($workspaceId);
        if ($workspace === null) {
            return;
        }
        $event = self::sanitize($payload);
        $workflows = Workflow::query()->where('workspace_id', $workspaceId)->where('status', 'active')->with('currentVersion')->get();
        foreach ($workflows as $workflow) {
            $def = $workflow->currentVersion?->definition;
            if ($def === null || $def['trigger']['type'] !== $type || ! Conditions::matches($def, $event)) {
                continue;
            }
            if ($occurredAt !== null && $workflow->activated_at !== null && $occurredAt < $workflow->activated_at) {
                continue;
            }
            $this->start($workflow, $type, $eventKey, $event, false);
        }
    }

    /**
     * Creates the run and its steps, then queues execution. Returns null for a duplicate event.
     *
     * @param  array<string, mixed>  $event
     */
    public function start(Workflow $workflow, string $type, string $eventKey, array $event, bool $dryRun): ?WorkflowRun
    {
        $version = $workflow->currentVersion;
        if ($version === null) {
            return null;
        }
        try {
            $run = DB::transaction(function () use ($workflow, $version, $type, $eventKey, $event, $dryRun): WorkflowRun {
                $run = WorkflowRun::query()->create([
                    'id' => (string) Str::uuid7(), 'workspace_id' => $workflow->workspace_id, 'workflow_id' => $workflow->id,
                    'workflow_version_id' => $version->id, 'trigger_type' => $type, 'event_key' => mb_substr($eventKey, 0, 191),
                    'event' => $event, 'dry_run' => $dryRun, 'status' => 'queued',
                ]);
                foreach ($version->definition['actions'] as $i => $action) {
                    WorkflowStep::query()->create([
                        'workspace_id' => $workflow->workspace_id, 'workflow_run_id' => $run->id, 'position' => $i,
                        'action' => $action['type'], 'config' => $action['config'], 'idempotency_key' => "{$run->id}:{$i}",
                    ]);
                }

                return $run;
            });
        } catch (UniqueConstraintViolationException) {
            return null; // already handled
        }
        if ($dryRun) {
            app(RunExecutor::class)->execute($run);

            return $run->refresh();
        }
        ExecuteRun::dispatch($run->id)->afterCommit();

        return $run;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    public static function sanitize(array $payload): array
    {
        $out = [];
        foreach (self::FIELDS as $k) {
            if (isset($payload[$k]) && is_scalar($payload[$k])) {
                $out[$k] = mb_substr((string) $payload[$k], 0, $k === 'text' ? 2000 : 300);
            }
        }

        return $out;
    }
}
