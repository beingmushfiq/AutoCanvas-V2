<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Application;

use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\WhatsApp\Domain\WaConversation;
use App\Modules\WhatsApp\Domain\WaFlow;
use App\Modules\WhatsApp\Domain\WaFlowRun;
use App\Modules\WhatsApp\Domain\WaFlowVersion;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Modules\WhatsApp\Notifications\WhatsAppNotification;
use App\Shared\Http\Errors\ApiException;

/**
 * Keyword-triggered flows (WHATSAPP_AUTOMATION.md §2, §4): messages, questions that capture an
 * answer, and hand-off to a person. They run only while automation is in control of the
 * conversation, send only inside the customer-service window, and say they're automated.
 */
final class FlowEngine
{
    public const BOT_PREFIX = 'Automated assistant: ';

    public function __construct(private readonly Sender $sender) {}

    public function hasActiveFlow(WaNumber $number): bool
    {
        return WaFlow::query()->where('phone_number_id', $number->id)->where('status', 'active')->exists();
    }

    public function onInbound(WaConversation $conversation, string $text): void
    {
        if ($conversation->control !== 'automation') {
            return; // a person is handling it
        }
        $run = WaFlowRun::query()->where('conversation_id', $conversation->id)->where('status', 'running')->latest()->first();
        if ($run !== null) {
            $steps = $this->steps($run);
            $current = $steps[$run->step] ?? null;
            if (($current['type'] ?? null) === 'question') {
                $answers = $run->answers;
                $answers[(string) ($current['field'] ?? 'answer_'.$run->step)] = mb_substr($text, 0, 500);
                $run->forceFill(['answers' => $answers, 'step' => $run->step + 1])->save();
            }
            $this->advance($conversation, $run);

            return;
        }
        $lower = mb_strtolower($text);
        $flow = WaFlow::query()->where('phone_number_id', $conversation->phone_number_id)->where('status', 'active')->orderBy('created_at')->get()
            ->first(fn (WaFlow $f): bool => collect($f->keywords)->contains(fn (string $k): bool => $k !== '' && str_contains($lower, mb_strtolower($k))));
        if ($flow === null) {
            return;
        }
        $run = WaFlowRun::query()->create([
            'workspace_id' => $conversation->workspace_id, 'flow_id' => $flow->id, 'flow_version' => $flow->version,
            'conversation_id' => $conversation->id, 'step' => 0, 'status' => 'running', 'answers' => [],
        ]);
        $this->advance($conversation, $run, first: true);
    }

    public function stop(WaConversation $conversation, string $why): void
    {
        WaFlowRun::query()->where('conversation_id', $conversation->id)->where('status', 'running')->update(['status' => 'stopped']);
    }

    /** Runs steps until a question waits for an answer, a hand-off, or the end. */
    private function advance(WaConversation $conversation, WaFlowRun $run, bool $first = false): void
    {
        $steps = $this->steps($run);
        while ($run->status === 'running') {
            $step = $steps[$run->step] ?? null;
            if ($step === null) {
                $run->forceFill(['status' => 'completed'])->save();
                break;
            }
            $text = trim($step['text']);
            if ($text !== '') {
                try {
                    $this->sender->queue($conversation, 'text', ($first ? self::BOT_PREFIX : '').$text, null, [], 'flow', null, "flow:{$run->id}:{$run->step}", flowRunId: $run->id);
                    $first = false;
                } catch (ApiException) {
                    // Outside the window or blocked: hand the conversation to a person rather than fail silently.
                    $this->handOff($conversation, $run);
                    break;
                }
            }
            if ($step['type'] === 'question') {
                break; // wait for the answer
            }
            if ($step['type'] === 'handoff') {
                $this->handOff($conversation, $run);
                break;
            }
            $run->forceFill(['step' => $run->step + 1])->save();
        }
    }

    private function handOff(WaConversation $conversation, WaFlowRun $run): void
    {
        $run->forceFill(['status' => 'handed_off'])->save();
        $conversation->forceFill(['control' => 'human', 'status' => 'open'])->save();
        $who = WorkspaceMembership::query()->with('user')->where('workspace_id', $conversation->workspace_id)->where('status', MembershipStatus::Active)->get()
            ->filter(fn (WorkspaceMembership $m): bool => in_array('inbox.moderate', $m->permissionKeys(), true));
        $assignee = $conversation->assigned_to ? $who->first(fn (WorkspaceMembership $m): bool => $m->user_id === $conversation->assigned_to) : null;
        foreach ($assignee ? [$assignee] : $who->all() as $m) {
            $m->user->notify(new WhatsAppNotification($conversation->workspace_id, $conversation->id, ($conversation->contact->name ?? '+'.$conversation->contact->wa_id).' needs a person on WhatsApp.'));
        }
    }

    /** @return list<array{type: string, text: string, field?: string|null}> the steps of the version the run started on */
    private function steps(WaFlowRun $run): array
    {
        $version = WaFlowVersion::query()->where('flow_id', $run->flow_id)->where('version', $run->flow_version)->first();

        return $version->steps ?? WaFlow::query()->findOrFail($run->flow_id)->steps;
    }
}
