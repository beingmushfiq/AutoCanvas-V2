<?php

declare(strict_types=1);

namespace App\Modules\Automation\Application;

use App\Modules\Ai\Application\GenerationService;
use App\Modules\Ai\Domain\AiGenerationJob;
use App\Modules\Ai\Jobs\RunGeneration;
use App\Modules\Analytics\Domain\MetricObservation;
use App\Modules\Automation\Domain\WorkflowRun;
use App\Modules\Automation\Domain\WorkflowStep;
use App\Modules\Automation\Notifications\AutomationNotification;
use App\Modules\Content\Application\ContentService;
use App\Modules\Identity\Domain\User;
use App\Modules\Inbox\Application\InboxService;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\Inbox\Domain\InboxMessage;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Http\Errors\ApiException;
use RuntimeException;

/**
 * Runs one action as a real member (the activator, or the approver), through the same services and
 * checks people use. Returns the step output; throws when the action can't complete.
 */
final class ActionRunner
{
    public function __construct(
        private readonly InboxService $inbox,
        private readonly GenerationService $generations,
        private readonly ContentService $content,
        private readonly PolicyEvaluator $policy,
    ) {}

    /** @return array{output: array<string, mixed>, credits: int} */
    public function run(WorkflowRun $run, WorkflowStep $step, User $actor): array
    {
        $ctx = $this->context($run, $actor);
        $event = $run->event;

        return match ($step->action) {
            'notify' => $this->notify($run, $step->config['user_ids'] ?? [], (string) ($step->config['message'] ?? ''), $actor),
            'assign_inbox' => $this->assign($ctx, $event, $step->config['user_id'] ?? null),
            'draft_reply' => $this->draftReply($ctx, $run, $step),
            'send_reply' => $this->sendReply($ctx, $run, $step),
            'draft_post' => $this->draftPost($ctx, $run, $step),
            'create_report' => $this->report($run, $step->config['user_ids'] ?? [], $actor),
            'wait' => $this->waitStep($step),
            'branch' => $this->branchStep($run, $step),
            default => throw new RuntimeException('Unknown action.'),
        };
    }

    /** @return array{output: array<string, mixed>, credits: int} */
    private function waitStep(WorkflowStep $step): array
    {
        $minutes = max(1, min(10080, (int) ($step->config['minutes'] ?? 60)));

        return [
            'output' => ['resume_at' => now()->addMinutes($minutes)->toIso8601String(), 'minutes' => $minutes],
            'credits' => 0,
        ];
    }

    /** @return array{output: array<string, mixed>, credits: int} */
    private function branchStep(WorkflowRun $run, WorkflowStep $step): array
    {
        $values = array_values(array_filter(array_map(fn ($v) => mb_strtolower(trim((string) $v)), is_array($step->config['values'] ?? null) ? $step->config['values'] : [])));
        $haystack = mb_strtolower(trim(((string) ($run->event['title'] ?? '')).' '.((string) ($run->event['text'] ?? ''))));
        $matched = $values === [] || array_filter($values, fn (string $w) => str_contains($haystack, $w)) !== [];

        return ['output' => ['matched' => $matched, 'skip_remaining' => ! $matched], 'credits' => 0];
    }

    /**
     * @param  list<string>  $userIds
     * @return array{output: array<string, mixed>, credits: int}
     */
    private function notify(WorkflowRun $run, array $userIds, string $message, User $fallback): array
    {
        $users = $userIds === [] ? collect([$fallback]) : User::query()->whereIn('id', $userIds)->get();
        $detail = isset($run->event['title']) ? " ({$run->event['title']})" : '';
        foreach ($users as $user) {
            $user->notify(new AutomationNotification('automation.message', $run->workspace_id, $run->workflow_id, $run->workflow->name, $message.$detail));
        }

        return ['output' => ['notified' => $users->count()], 'credits' => 0];
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array{output: array<string, mixed>, credits: int}
     */
    private function assign(WorkspaceContext $ctx, array $event, mixed $userId): array
    {
        $conversation = $this->conversation($ctx, $event);
        $this->inbox->assign($ctx, $conversation, is_string($userId) ? $userId : $ctx->user->id);

        return ['output' => ['conversation_id' => $conversation->id, 'assigned_to' => $conversation->refresh()->assigned_to], 'credits' => 0];
    }

    /** @return array{output: array<string, mixed>, credits: int} */
    private function draftReply(WorkspaceContext $ctx, WorkflowRun $run, WorkflowStep $step): array
    {
        $conversation = $this->conversation($ctx, $run->event);
        if ($conversation->brand_id === null) {
            throw new RuntimeException('The account isn\'t assigned to a brand, so there is no voice to reply in.');
        }
        $comment = (string) InboxMessage::query()->where('inbox_conversation_id', $conversation->id)->where('direction', 'in')->latest('occurred_at')->value('body');
        $job = $this->generate($ctx, $step, [
            'task_type' => 'reply', 'brand_id' => $conversation->brand_id, 'instructions' => 'Reply to this comment on our post.',
            'draft' => $comment, 'variants' => 1,
        ]);
        $output = $job->outputs->first();
        if ($output === null) {
            throw new RuntimeException('The AI didn\'t return a draft.');
        }
        $this->inbox->saveDraft($ctx, $conversation, $output->text);

        return ['output' => ['generation_id' => $job->id, 'conversation_id' => $conversation->id, 'text' => $output->text, 'issues' => $output->issues], 'credits' => $job->charged_credits];
    }

    /** @return array{output: array<string, mixed>, credits: int} */
    private function sendReply(WorkspaceContext $ctx, WorkflowRun $run, WorkflowStep $step): array
    {
        $conversation = $this->conversation($ctx, $run->event);
        $draft = $this->policy->previousOutput($run, $step, 'draft_reply');
        $text = is_string($draft['text'] ?? null) ? $draft['text'] : throw new RuntimeException('There is no reply draft to send.');
        $message = $this->inbox->send($ctx, $conversation, $text);
        if ($message->status !== 'sent') {
            throw new RuntimeException($message->status === 'unknown'
                ? 'The network didn\'t confirm the reply. Check the post before retrying from the inbox.'
                : ($message->error ?? 'The network didn\'t accept the reply.'));
        }

        return ['output' => ['message_id' => $message->id, 'external_id' => $message->external_id], 'credits' => 0];
    }

    /** @return array{output: array<string, mixed>, credits: int} */
    private function draftPost(WorkspaceContext $ctx, WorkflowRun $run, WorkflowStep $step): array
    {
        $brandId = (string) $step->config['brand_id'];
        $sources = isset($run->event['feed_item_id']) ? [$run->event['feed_item_id']] : [];
        $job = $this->generate($ctx, $step, [
            'task_type' => 'copy', 'brand_id' => $brandId, 'instructions' => (string) $step->config['instructions'],
            'variants' => 1, 'source_feed_item_ids' => $sources,
        ]);
        $text = $job->outputs->first()->text ?? throw new RuntimeException('The AI didn\'t return a draft.');
        $title = 'Automation: '.mb_substr((string) ($run->event['title'] ?? $run->workflow->name), 0, 150);
        $item = $this->content->create($ctx, ['brand_id' => $brandId, 'title' => $title, 'text' => $text]);

        return ['output' => ['content_id' => $item->id, 'generation_id' => $job->id], 'credits' => $job->charged_credits];
    }

    /**
     * @param  list<string>  $userIds
     * @return array{output: array<string, mixed>, credits: int}
     */
    private function report(WorkflowRun $run, array $userIds, User $actor): array
    {
        $since = now()->subDays(7);
        $published = PublishingDestination::query()->where('workspace_id', $run->workspace_id)->where('status', 'published')->where('published_at', '>=', $since)->count();
        $impressions = MetricObservation::query()->where('workspace_id', $run->workspace_id)->where('metric_key', 'impressions')->where('granularity', 'day')
            ->where('period_key', '>=', $since->toDateString())->with([])->get()->groupBy('social_account_id')->map->sum('value');
        $parts = ["Last 7 days: {$published} posts published."];
        if ($impressions->isNotEmpty()) {
            $parts[] = 'Impressions by account (each network counts differently): '.$impressions->map(fn ($v, $id) => SocialAccount::query()->whereKey($id)->value('display_name').' '.number_format((int) $v))->implode(', ').'.';
        }

        return $this->notify($run, $userIds, implode(' ', $parts), $actor);
    }

    /** @param array{task_type: string, brand_id: string, instructions: string, draft?: string|null, variants?: int, source_feed_item_ids?: list<string>} $data */
    private function generate(WorkspaceContext $ctx, WorkflowStep $step, array $data): AiGenerationJob
    {
        $data['provider'] = (string) $step->config['provider'];
        $data['billing_mode'] = 'auto';
        $job = $this->generations->request($ctx, $data, 'automation-'.$step->id);
        // Run it now so the next step can use the result; a queued duplicate finds nothing to claim.
        app()->call([new RunGeneration($job->id), 'handle']);
        $job->refresh()->load('outputs');
        if ($job->status !== AiGenerationJob::COMPLETED) {
            throw new RuntimeException($job->error_message ?? 'The AI generation failed.');
        }

        return $job;
    }

    /** @param array<string, mixed> $event */
    private function conversation(WorkspaceContext $ctx, array $event): InboxConversation
    {
        return InboxConversation::query()->where('workspace_id', $ctx->workspace->id)->whereKey($event['conversation_id'] ?? '')->first()
            ?? throw new RuntimeException('The conversation no longer exists.');
    }

    private function context(WorkflowRun $run, User $actor): WorkspaceContext
    {
        $workspace = Workspace::query()->findOrFail($run->workspace_id);
        $membership = WorkspaceMembership::query()->where('workspace_id', $workspace->id)->where('user_id', $actor->id)->where('status', 'active')->with('roles.permissions')->first()
            ?? throw new ApiException('forbidden', 'This person is no longer a member of the workspace.', 403);

        return new WorkspaceContext($workspace, $membership, $actor);
    }
}
