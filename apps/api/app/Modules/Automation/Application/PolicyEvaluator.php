<?php

declare(strict_types=1);

namespace App\Modules\Automation\Application;

use App\Modules\Ai\Application\ProviderCatalog;
use App\Modules\Automation\Domain\Workflow;
use App\Modules\Automation\Domain\WorkflowRun;
use App\Modules\Automation\Domain\WorkflowStep;
use App\Modules\Identity\Domain\User;
use App\Modules\SocialConnections\Application\CapabilityGuard;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use Carbon\CarbonImmutable;

/**
 * Decides, immediately before each step, whether it may run (AUTOMATION.md §3–§5,
 * SOCIAL_MEDIA_AUTOMATION.md §5). Outcomes: allow, approve (a person must decide), defer (try
 * later) or block. A workflow never acts with more permission than its activator had when it was
 * activated, or has now.
 *
 * @phpstan-type Check array{key: string, ok: bool, detail: string}
 * @phpstan-type Decision array{outcome: string, reasons: list<string>, checks: list<Check>, resume_at: string|null}
 */
final class PolicyEvaluator
{
    private const RANK = ['allow' => 0, 'approve' => 1, 'defer' => 2, 'block' => 3];

    public function __construct(private readonly CapabilityGuard $guard, private readonly ProviderCatalog $providers) {}

    /** @return Decision */
    public function evaluate(WorkflowRun $run, WorkflowStep $step, ?User $approver = null): array
    {
        $workflow = $run->workflow;
        $workspace = Workspace::query()->findOrFail($run->workspace_id);
        $def = $run->version->definition;
        $action = Catalog::ACTIONS[$step->action];
        $event = $run->event;
        $checks = [];
        $outcome = 'allow';
        $resumeAt = null;
        $add = function (string $key, bool $ok, string $detail, string $fail = 'block') use (&$checks, &$outcome): void {
            $checks[] = ['key' => $key, 'ok' => $ok, 'detail' => $detail];
            if (! $ok && self::RANK[$fail] > self::RANK[$outcome]) {
                $outcome = $fail;
            }
        };

        // 1. Stops.
        $add('emergency_stop', $workspace->automation_paused_at === null, $workspace->automation_paused_at === null ? 'Automations are running.' : 'All automations in this workspace are stopped.');
        if (! $run->dry_run) {
            $add('workflow_active', $workflow->status === 'active', $workflow->status === 'active' ? 'The workflow is active.' : 'The workflow is paused.');
        }

        // 2. Who it acts as: never more than the activator had at activation, or has now.
        $activator = $workflow->activated_by ?? $workflow->created_by;
        $now = $activator === null ? [] : $this->permissions($workspace, $activator);
        $then = $run->dry_run ? $now : ($workflow->activated_permissions ?? []);
        $missing = array_values(array_diff($action['permission'], array_intersect($now, $then)));
        $add('permissions', $missing === [], $missing === [] ? 'The person who activated it may do this.' : 'The person who activated this workflow can\'t do this any more ('.implode(', ', $missing).').');
        if ($approver !== null) {
            $approverMissing = array_values(array_diff($action['permission'], $this->permissions($workspace, $approver->id)));
            $add('approver', $approverMissing === [], $approverMissing === [] ? "{$approver->name} may approve this." : "{$approver->name} can't approve this.");
        }

        // 3. The account it acts on: in scope, not paused, and currently able to do this.
        $account = isset($event['account_id']) ? SocialAccount::query()->where('workspace_id', $workspace->id)->whereKey((string) $event['account_id'])->first() : null;
        // Every outside action today (sending a reply) works on a conversation, so this covers them too.
        if ($action['conversation']) {
            $add('account', $account !== null && $account->status === 'active', $account !== null ? "Account: {$account->display_name}." : 'The account is no longer connected.');
            if ($account !== null) {
                $add('account_paused', $account->automation_paused_at === null, $account->automation_paused_at === null ? 'Automations are on for this account.' : 'Automations are paused for this account.');
            }
            if ($action['external']) {
                $inScope = $account !== null && in_array($account->id, $def['scope']['account_ids'], true);
                $add('scope', $inScope, $inScope ? 'The account is in this workflow\'s scope.' : 'This workflow isn\'t allowed to act on this account.');
            }
            if ($action['capability'] !== null && $account !== null) {
                $reason = $this->guard->reason($account, $action['capability']);
                $add('capability', $reason === null, $reason ?? 'The account currently supports this.');
            }
        }

        // 4. Content checks: a reply that failed brand checks always goes to a person.
        if ($step->action === 'send_reply' && $run->dry_run) {
            $add('draft', true, 'Would send the reply drafted in the step before.');
        } elseif ($step->action === 'send_reply') {
            $draft = $this->previousOutput($run, $step, 'draft_reply');
            $text = is_string($draft['text'] ?? null) ? $draft['text'] : '';
            $add('draft', $text !== '', $text !== '' ? 'A reply draft is ready.' : 'There is no reply draft to send.');
            $issues = is_array($draft['issues'] ?? null) ? $draft['issues'] : [];
            $add('content_checks', $issues === [], $issues === [] ? 'The draft passed brand checks.' : 'The draft has issues to review: '.implode('; ', array_column($issues, 'message')), 'approve');
        }

        // 5. Autonomy: outside actions need a person unless allowlisted under Autopilot.
        if ($action['external'] && $approver === null) {
            $allowed = $workflow->mode === 'autopilot' && in_array($step->action, $def['autopilot_allowlist'], true);
            $detail = match (true) {
                $allowed => 'Autopilot may do this: it is allowlisted.',
                $workflow->mode === 'autopilot' => 'Autopilot, but this action isn\'t allowlisted, so a person decides.',
                default => ucfirst($workflow->mode).' mode: a person decides on actions outside AutoCanvas.',
            };
            $add('autonomy', $allowed, $detail, 'approve');
        }

        // 6. Caps, quiet hours and cooldown (server-side, every time).
        /** @var array{daily_cap: int, weekly_cap: int, cooldown_minutes: int, max_credits_per_day: int, quiet_hours: array{start: string, end: string, timezone: string}|null} $g */
        $g = $def['guardrails'];
        // Caps count actions that reach outside AutoCanvas; AI work is limited by the credit budget below.
        if ($action['external']) {
            $today = $this->counted($workflow, CarbonImmutable::now('UTC')->startOfDay());
            $week = $this->counted($workflow, CarbonImmutable::now('UTC')->startOfWeek());
            $add('daily_cap', $today < $g['daily_cap'], "{$today} of {$g['daily_cap']} outside actions used today.");
            $add('weekly_cap', $week < $g['weekly_cap'], "{$week} of {$g['weekly_cap']} outside actions used this week.");
        }
        if ($action['external'] && $approver === null && is_array($g['quiet_hours'])) {
            $end = self::quietUntil($g['quiet_hours']);
            if ($end !== null) {
                $resumeAt = $end->toIso8601String();
            }
            $add('quiet_hours', $end === null, $end === null ? 'Outside quiet hours.' : 'Quiet hours: waits until '.$end->setTimezone($g['quiet_hours']['timezone'])->format('H:i').'.', 'defer');
        }
        if ($step->action === 'send_reply' && isset($event['conversation_id'])) {
            $already = WorkflowStep::query()->where('action', 'send_reply')->where('status', 'completed')
                ->whereHas('run', fn ($q) => $q->where('workspace_id', $workspace->id)->where('dry_run', false)->where('event->conversation_id', $event['conversation_id']))
                ->exists();
            $add('duplicate', ! $already, $already ? 'An automation already replied to this conversation.' : 'No automated reply has been sent here yet.');
            $last = $account === null ? null : WorkflowStep::query()->where('action', 'send_reply')->where('status', 'completed')
                ->whereHas('run', fn ($q) => $q->where('workflow_id', $workflow->id)->where('event->account_id', $account->id))->max('finished_at');
            if ($last !== null && $approver === null && $g['cooldown_minutes'] > 0) {
                $until = CarbonImmutable::parse((string) $last)->addMinutes((int) $g['cooldown_minutes']);
                if ($until->isFuture()) {
                    $resumeAt = $until->toIso8601String();
                }
                $add('cooldown', ! $until->isFuture(), $until->isFuture() ? 'Cooling down: one automated reply per '.$g['cooldown_minutes'].' minutes on this account.' : 'Cooldown has passed.', 'defer');
            }
        }

        // 7. Budget for AI steps.
        if ($action['ai']) {
            $spent = (int) WorkflowStep::query()->whereHas('run', fn ($q) => $q->where('workflow_id', $workflow->id))
                ->where('finished_at', '>=', CarbonImmutable::now('UTC')->startOfDay())->sum('credits');
            $provider = (string) ($step->config['provider'] ?? 'simulated');
            $estimate = (int) (collect($this->providers->describe($workspace, 1500))->firstWhere('key', $provider)['max_credits_per_run'] ?? 0);
            $add('budget', $spent + $estimate <= $g['max_credits_per_day'], "{$spent} of {$g['max_credits_per_day']} credits used today; this step may use up to {$estimate}.");
        }

        $reasons = array_values(array_map(fn (array $c) => $c['detail'], array_filter($checks, fn (array $c) => ! $c['ok'])));

        return ['outcome' => $outcome, 'reasons' => $reasons, 'checks' => $checks, 'resume_at' => $outcome === 'defer' ? $resumeAt : null];
    }

    /** @return array<string, mixed>|null */
    public function previousOutput(WorkflowRun $run, WorkflowStep $step, string $action): ?array
    {
        $prev = WorkflowStep::query()->where('workflow_run_id', $run->id)->where('position', '<', $step->position)
            ->where('action', $action)->orderByDesc('position')->first();

        return $prev?->output;
    }

    /** @return list<string> */
    private function permissions(Workspace $workspace, string $userId): array
    {
        $m = WorkspaceMembership::query()->where('workspace_id', $workspace->id)->where('user_id', $userId)->where('status', 'active')->first();

        return $m === null ? [] : $m->permissionKeys();
    }

    /** Outside actions this workflow completed since a time. */
    private function counted(Workflow $workflow, CarbonImmutable $since): int
    {
        $keys = array_keys(array_filter(Catalog::ACTIONS, fn (array $a) => $a['external']));

        return WorkflowStep::query()->whereIn('action', $keys)->where('status', 'completed')->where('finished_at', '>=', $since)
            ->whereHas('run', fn ($q) => $q->where('workflow_id', $workflow->id)->where('dry_run', false))->count();
    }

    /**
     * When quiet hours are on now, the moment they end; otherwise null.
     *
     * @param  array{start: string, end: string, timezone: string}  $q
     */
    public static function quietUntil(array $q): ?CarbonImmutable
    {
        $now = CarbonImmutable::now($q['timezone']);
        $start = $now->setTimeFromTimeString($q['start']);
        $end = $now->setTimeFromTimeString($q['end']);
        if ($start->lte($end)) {
            return $now->gte($start) && $now->lt($end) ? $end->utc() : null;
        }
        // Spans midnight, e.g. 22:00–07:00.
        if ($now->gte($start)) {
            return $end->addDay()->utc();
        }

        return $now->lt($end) ? $end->utc() : null;
    }
}
