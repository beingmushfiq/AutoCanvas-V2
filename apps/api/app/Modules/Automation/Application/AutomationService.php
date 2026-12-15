<?php

declare(strict_types=1);

namespace App\Modules\Automation\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Automation\Domain\Workflow;
use App\Modules\Automation\Domain\WorkflowRun;
use App\Modules\Automation\Domain\WorkflowVersion;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Inbox\Domain\InboxMessage;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Managing workflows and the stop switches (AUTOMATION.md §1, §6). */
final class AutomationService
{
    public function __construct(
        private readonly DefinitionValidator $validator,
        private readonly AutomationEvents $events,
        private readonly AuditLog $audit,
        private readonly Entitlements $entitlements,
    ) {}

    /** @param array<string, mixed> $definition */
    public function create(WorkspaceContext $ctx, string $name, array $definition, ?string $recipe): Workflow
    {
        $clean = $this->validator->validate($ctx->workspace, $definition);

        return DB::transaction(function () use ($ctx, $name, $clean, $recipe): Workflow {
            $workflow = Workflow::query()->create(['workspace_id' => $ctx->workspace->id, 'name' => $name, 'recipe' => $recipe, 'created_by' => $ctx->user->id]);
            $this->addVersion($ctx, $workflow, $clean);
            $this->audit->record('automation.created', $ctx->workspace, $workflow, ['recipe' => $recipe]);

            return $workflow->refresh();
        });
    }

    /**
     * A change is a new version. An active workflow is paused so someone re-activates it knowingly.
     *
     * @param  array<string, mixed>|null  $definition
     */
    public function update(WorkspaceContext $ctx, Workflow $workflow, ?string $name, ?array $definition): Workflow
    {
        $clean = $definition === null ? null : $this->validator->validate($ctx->workspace, $definition);

        return DB::transaction(function () use ($ctx, $workflow, $name, $clean): Workflow {
            if ($name !== null) {
                $workflow->name = $name;
            }
            if ($clean !== null) {
                $this->addVersion($ctx, $workflow, $clean);
                if ($workflow->status === 'active') {
                    $workflow->status = 'paused';
                }
            }
            $workflow->save();
            $this->audit->record('automation.updated', $ctx->workspace, $workflow, ['new_version' => $clean !== null]);

            return $workflow->refresh();
        });
    }

    /** Records who activated it and what they could do then: the workflow can never do more. */
    public function activate(WorkspaceContext $ctx, Workflow $workflow, string $mode): Workflow
    {
        if (! in_array($mode, ['assistant', 'copilot', 'autopilot'], true)) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['mode' => ['Choose Assistant, Copilot or Autopilot.']]]);
        }
        if ($mode === 'autopilot' && ! $ctx->can('workspace.manage')) {
            throw new ApiException('forbidden', 'Only workspace owners and admins can turn on Autopilot.', 403, ['permission' => 'workspace.manage']);
        }
        if ($workflow->status !== 'active') {
            $this->entitlements->ensure($ctx->workspace, 'active_workflows');
        }
        $version = $workflow->currentVersion ?? throw new ApiException('automation.no_definition', 'This workflow has nothing to run yet.', 422);
        $def = $version->definition;
        $external = array_filter($def['actions'], fn (array $a): bool => (bool) (Catalog::ACTIONS[$a['type']]['external'] ?? false));
        if ($external !== [] && $def['scope']['account_ids'] === []) {
            // Drafts may leave this open (recipes do); acting outside AutoCanvas needs an explicit scope.
            throw new ApiException('validation_failed', 'Choose which accounts this workflow may act on before activating it.', 422, ['fields' => ['scope.account_ids' => ['Choose which accounts this workflow may reply from.']]]);
        }
        $workflow->forceFill([
            'status' => 'active', 'mode' => $mode, 'activated_by' => $ctx->user->id,
            'activated_permissions' => $ctx->membership->permissionKeys(), 'activated_at' => now(),
            'next_run_at' => $def['trigger']['type'] === 'schedule' ? self::nextRun($def['trigger']['config']) : null,
        ])->save();
        $this->audit->record('automation.activated', $ctx->workspace, $workflow, ['mode' => $mode, 'version' => $version->version, 'autopilot_allowlist' => $def['autopilot_allowlist']]);

        return $workflow;
    }

    public function pause(WorkspaceContext $ctx, Workflow $workflow): Workflow
    {
        $workflow->forceFill(['status' => 'paused'])->save();
        $this->audit->record('automation.paused', $ctx->workspace, $workflow);

        return $workflow;
    }

    public function runNow(WorkspaceContext $ctx, Workflow $workflow): WorkflowRun
    {
        $type = $workflow->currentVersion?->definition['trigger']['type'];
        if (! in_array($type, ['manual', 'schedule'], true)) {
            throw new ApiException('automation.not_manual', 'This workflow runs when its event happens. Use a dry run to preview it.', 422);
        }
        if ($workflow->status !== 'active') {
            throw new ApiException('automation.not_active', 'Activate the workflow before running it.', 409);
        }

        return $this->events->start($workflow, 'manual', 'manual:'.Str::uuid7(), ['title' => "Run by {$ctx->user->name}"], false)
            ?? throw new ApiException('automation.duplicate', 'This run already exists.', 409);
    }

    /**
     * Shows what would happen, step by step, without doing anything. Uses the most recent real
     * event that fits (for example the latest comment), or an empty one.
     */
    public function dryRun(WorkspaceContext $ctx, Workflow $workflow): WorkflowRun
    {
        $def = ($workflow->currentVersion ?? throw new ApiException('automation.no_definition', 'This workflow has nothing to run yet.', 422))->definition;
        $event = ['title' => 'Dry run'];
        if ($def['trigger']['type'] === 'comment.received') {
            $message = InboxMessage::query()->where('workspace_id', $ctx->workspace->id)->where('direction', 'in')
                ->when($def['scope']['account_ids'] !== [], fn ($q) => $q->whereHas('conversation', fn ($c) => $c->whereIn('social_account_id', $def['scope']['account_ids'])))
                ->latest('occurred_at')->with('conversation')->first();
            if ($message !== null) {
                $event = AutomationEvents::sanitize([
                    'conversation_id' => $message->inbox_conversation_id, 'message_id' => $message->id, 'account_id' => $message->conversation->social_account_id,
                    'brand_id' => $message->conversation->brand_id, 'text' => $message->body, 'title' => 'Latest comment from '.$message->author_name,
                ]);
            }
        }

        return $this->events->start($workflow, $def['trigger']['type'], 'dry:'.Str::uuid7(), $event, true)
            ?? throw new ApiException('automation.duplicate', 'This run already exists.', 409);
    }

    public function setEmergencyStop(WorkspaceContext $ctx, bool $stopped): void
    {
        $ctx->workspace->forceFill(['automation_paused_at' => $stopped ? now() : null, 'automation_paused_by' => $stopped ? $ctx->user->id : null])->save();
        $this->audit->record($stopped ? 'automation.emergency_stop' : 'automation.resumed', $ctx->workspace, null);
    }

    public function setAccountPaused(WorkspaceContext $ctx, SocialAccount $account, bool $paused): void
    {
        $account->forceFill(['automation_paused_at' => $paused ? now() : null])->save();
        $this->audit->record($paused ? 'automation.account_paused' : 'automation.account_resumed', $ctx->workspace, $account);
    }

    /** @param array<string, mixed> $config */
    public static function nextRun(array $config, ?CarbonImmutable $after = null): CarbonImmutable
    {
        $tz = (string) $config['timezone'];
        $now = ($after ?? CarbonImmutable::now())->setTimezone($tz);
        $days = $config['weekdays'] === [] ? [1, 2, 3, 4, 5, 6, 7] : $config['weekdays'];
        for ($i = 0; $i <= 7; $i++) {
            $candidate = $now->addDays($i)->setTimeFromTimeString((string) $config['time']);
            if ($candidate->gt($now) && in_array($candidate->dayOfWeekIso, $days, true)) {
                return $candidate->utc();
            }
        }

        return $now->addWeek()->utc();
    }

    /** @param array<string, mixed> $clean */
    private function addVersion(WorkspaceContext $ctx, Workflow $workflow, array $clean): void
    {
        $next = (int) WorkflowVersion::query()->where('workflow_id', $workflow->id)->max('version') + 1;
        $version = WorkflowVersion::query()->create(['workflow_id' => $workflow->id, 'version' => $next, 'definition' => $clean, 'created_by' => $ctx->user->id, 'created_at' => now()]);
        $workflow->current_version_id = $version->id;
        $workflow->save();
    }
}
