<?php

declare(strict_types=1);

namespace App\Modules\Automation\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Automation\Domain\WorkflowRun;
use App\Modules\Automation\Domain\WorkflowStep;
use App\Modules\Automation\Notifications\AutomationNotification;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * Runs a workflow's steps in order (E11-03). Each step is claimed with a lease, evaluated by the
 * policy immediately before acting, and recorded with its decision, output and cost. A step that
 * needs a person pauses the run; approval resumes it. Dry runs evaluate everything and change nothing.
 */
final class RunExecutor
{
    public function __construct(
        private readonly PolicyEvaluator $policy,
        private readonly ActionRunner $actions,
        private readonly AuditLog $audit,
    ) {}

    public function execute(WorkflowRun $run): void
    {
        $run->loadMissing(['workflow', 'version']);
        if (in_array($run->status, ['completed', 'blocked', 'failed', 'cancelled'], true)) {
            return;
        }
        $run->forceFill(['status' => 'running', 'started_at' => $run->started_at ?? now(), 'resume_at' => null])->save();

        foreach ($run->steps()->get() as $step) {
            if (in_array($step->status, ['completed', 'skipped'], true)) {
                continue;
            }
            if ($step->status === 'waiting_approval') {
                $run->forceFill(['status' => 'waiting'])->save();

                return;
            }
            // Lease: another worker holding this step means we stop here.
            $claimed = WorkflowStep::query()->whereKey($step->id)->where('status', 'pending')
                ->where(fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<', now()))
                ->update(['lease_until' => now()->addMinutes(5)]);
            if ($claimed === 0) {
                return;
            }
            $step->refresh();
            $decision = $this->policy->evaluate($run, $step);
            $step->forceFill(['decision' => $decision])->save();

            if ($run->dry_run) {
                $step->forceFill(['status' => 'skipped', 'lease_until' => null, 'finished_at' => now()])->save();

                continue;
            }
            if (! $this->apply($run, $step, $decision, null)) {
                return;
            }
        }

        if ($run->dry_run) {
            $blocked = $run->steps()->get()->filter(fn (WorkflowStep $s) => ($s->decision['outcome'] ?? '') === 'block')->count();
            $run->forceFill(['status' => 'completed', 'summary' => $blocked === 0 ? 'Dry run: every step would run or wait for approval.' : "Dry run: {$blocked} step(s) would be blocked.", 'finished_at' => now()])->save();

            return;
        }
        $run->forceFill(['status' => 'completed', 'summary' => 'All steps finished.', 'finished_at' => now()])->save();
    }

    /** A person approves a waiting step: re-check with their permissions, run it, then continue. */
    public function approve(WorkflowStep $step, User $approver): void
    {
        $run = $step->run->loadMissing(['workflow', 'version']);
        if ($step->status !== 'waiting_approval') {
            throw new ApiException('automation.not_waiting', 'This step isn\'t waiting for approval.', 409);
        }
        $decision = $this->policy->evaluate($run, $step, $approver);
        $step->forceFill(['decision' => $decision, 'approved_by' => $approver->id, 'decided_at' => now(), 'status' => 'pending'])->save();
        if ($this->apply($run, $step, $decision, $approver)) {
            $this->execute($run->refresh());
        }
    }

    public function reject(WorkflowStep $step, User $user): void
    {
        if ($step->status !== 'waiting_approval') {
            throw new ApiException('automation.not_waiting', 'This step isn\'t waiting for approval.', 409);
        }
        $step->forceFill(['status' => 'skipped', 'approved_by' => $user->id, 'decided_at' => now(), 'error' => "Declined by {$user->name}."])->save();
        $step->run->forceFill(['status' => 'cancelled', 'summary' => "Stopped: {$user->name} declined “".(Catalog::ACTIONS[$step->action]['label']).'”.', 'finished_at' => now()])->save();
        $this->audit->record('automation.step_declined', Workspace::query()->find($step->workspace_id), $step, ['action' => $step->action], $user);
    }

    /**
     * Acts on a decision. Returns true when the run may continue to the next step.
     *
     * @param  array{outcome: string, reasons: list<string>, checks: list<array<string, mixed>>, resume_at: string|null}  $decision
     */
    private function apply(WorkflowRun $run, WorkflowStep $step, array $decision, ?User $approver): bool
    {
        $label = Catalog::ACTIONS[$step->action]['label'];
        if ($decision['outcome'] === 'block') {
            $step->forceFill(['status' => 'blocked', 'lease_until' => null, 'finished_at' => now(), 'error' => $decision['reasons'][0] ?? 'Blocked by policy.'])->save();
            $run->forceFill(['status' => 'blocked', 'summary' => "Stopped at “{$label}”: ".($decision['reasons'][0] ?? 'blocked by policy.'), 'finished_at' => now()])->save();

            return false;
        }
        if ($decision['outcome'] === 'defer') {
            $step->forceFill(['lease_until' => null])->save();
            $run->forceFill(['status' => 'waiting', 'resume_at' => $decision['resume_at'] ? Carbon::parse($decision['resume_at']) : now()->addMinutes(15), 'summary' => "Waiting: {$decision['reasons'][0]}"])->save();

            return false;
        }
        if ($decision['outcome'] === 'approve' && $approver === null) {
            $step->forceFill(['status' => 'waiting_approval', 'lease_until' => null])->save();
            $run->forceFill(['status' => 'waiting', 'summary' => "Waiting for approval: {$label}."])->save();
            $this->askForApproval($run, $label);

            return false;
        }

        $actor = $approver ?? User::query()->find($run->workflow->activated_by ?? $run->workflow->created_by);
        $step->forceFill(['status' => 'running', 'started_at' => now()])->save();
        try {
            if ($actor === null) {
                throw new RuntimeException('Nobody can act for this workflow.');
            }
            $result = $this->actions->run($run, $step, $actor);
            $step->forceFill(['status' => 'completed', 'output' => $result['output'], 'credits' => $result['credits'], 'lease_until' => null, 'finished_at' => now()])->save();
            if (Catalog::ACTIONS[$step->action]['external']) {
                $this->audit->record('automation.external_action', Workspace::query()->find($run->workspace_id), $step, ['action' => $step->action, 'workflow_id' => $run->workflow_id, 'approved_by' => $approver?->id], $actor);
            }
            if ($step->action === 'wait' && is_string($result['output']['resume_at'] ?? null)) {
                $run->forceFill(['status' => 'waiting', 'resume_at' => Carbon::parse($result['output']['resume_at']), 'summary' => 'Waiting before continuing.'])->save();

                return false;
            }
            if ($step->action === 'branch' && ($result['output']['skip_remaining'] ?? false) === true) {
                $run->steps()->where('position', '>', $step->position)->where('status', 'pending')
                    ->update(['status' => 'skipped', 'finished_at' => now(), 'error' => 'Skipped: branch condition did not match.']);
                $run->forceFill(['status' => 'completed', 'summary' => 'Finished early: branch condition did not match.', 'finished_at' => now()])->save();

                return false;
            }

            return true;
        } catch (ApiException|RuntimeException $e) {
            $step->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 300), 'lease_until' => null, 'finished_at' => now()])->save();
            $run->forceFill(['status' => 'failed', 'summary' => "“{$label}” failed: ".mb_substr($e->getMessage(), 0, 200), 'finished_at' => now()])->save();

            return false;
        } catch (Throwable $e) {
            report($e);
            $step->forceFill(['status' => 'failed', 'error' => 'Something went wrong running this step.', 'lease_until' => null, 'finished_at' => now()])->save();
            $run->forceFill(['status' => 'failed', 'summary' => "“{$label}” failed unexpectedly.", 'finished_at' => now()])->save();

            return false;
        }
    }

    private function askForApproval(WorkflowRun $run, string $label): void
    {
        $who = User::query()->find($run->workflow->activated_by ?? $run->workflow->created_by);
        $who?->notify(new AutomationNotification('automation.approval_needed', $run->workspace_id, $run->workflow_id, $run->workflow->name, "“{$run->workflow->name}” wants to: {$label}. Review it before it runs."));
    }
}
