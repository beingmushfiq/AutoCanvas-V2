<?php

declare(strict_types=1);

namespace App\Modules\Automation\Application;

/**
 * Prebuilt starting points (E17-02). Each becomes an ordinary draft workflow the owner reviews
 * before activating; all start in Assistant mode with nothing allowlisted.
 */
final class Recipes
{
    /** @return array<string, array{name: string, description: string, definition: array<string, mixed>}> */
    public static function all(): array
    {
        $guard = ['daily_cap' => 20, 'weekly_cap' => 100, 'quiet_hours' => null, 'cooldown_minutes' => 60, 'max_credits_per_day' => 200];

        return [
            'comment-triage' => [
                'name' => 'Triage new comments',
                'description' => 'Assign each new comment to someone and prepare an AI reply draft for them to check.',
                'definition' => ['trigger' => ['type' => 'comment.received', 'config' => []], 'conditions' => [], 'actions' => [
                    ['type' => 'assign_inbox', 'config' => ['user_id' => null]],
                    ['type' => 'draft_reply', 'config' => ['provider' => 'simulated']],
                ], 'guardrails' => $guard, 'scope' => ['account_ids' => []], 'autopilot_allowlist' => []],
            ],
            'faq-replies' => [
                'name' => 'Answer common questions',
                'description' => 'When a comment asks about opening hours or delivery, draft a reply and send it once approved.',
                'definition' => ['trigger' => ['type' => 'comment.received', 'config' => []], 'conditions' => [
                    ['type' => 'text_contains', 'config' => ['values' => ['open', 'hours', 'deliver']]],
                ], 'actions' => [
                    ['type' => 'draft_reply', 'config' => ['provider' => 'simulated']],
                    ['type' => 'send_reply', 'config' => []],
                ], 'guardrails' => ['quiet_hours' => ['start' => '22:00', 'end' => '07:00', 'timezone' => 'UTC'], 'daily_cap' => 10] + $guard, 'scope' => ['account_ids' => []], 'autopilot_allowlist' => []],
            ],
            'failed-post-alert' => [
                'name' => 'Alert on failed posts',
                'description' => 'Notify the team as soon as a post can\'t be published.',
                'definition' => ['trigger' => ['type' => 'post.failed', 'config' => []], 'conditions' => [], 'actions' => [
                    ['type' => 'notify', 'config' => ['user_ids' => [], 'message' => 'A post failed to publish. Open it to see why and retry.']],
                ], 'guardrails' => $guard, 'scope' => ['account_ids' => []], 'autopilot_allowlist' => []],
            ],
            'weekly-digest' => [
                'name' => 'Weekly performance digest',
                'description' => 'Every Monday morning, send the team last week\'s numbers.',
                'definition' => ['trigger' => ['type' => 'schedule', 'config' => ['time' => '09:00', 'timezone' => 'UTC', 'weekdays' => [1]]], 'conditions' => [], 'actions' => [
                    ['type' => 'create_report', 'config' => ['user_ids' => []]],
                ], 'guardrails' => $guard, 'scope' => ['account_ids' => []], 'autopilot_allowlist' => []],
            ],
            'keyword-watch' => [
                'name' => 'Turn trending topics into drafts',
                'description' => 'When your feeds mention chosen keywords, draft a post about it for review.',
                'definition' => ['trigger' => ['type' => 'keyword.detected', 'config' => ['keywords' => ['cold brew']]], 'conditions' => [], 'actions' => [
                    ['type' => 'draft_post', 'config' => ['brand_id' => null, 'provider' => 'simulated', 'instructions' => 'Write a post inspired by this item, in our voice.']],
                    ['type' => 'notify', 'config' => ['user_ids' => [], 'message' => 'A new draft is ready for review.']],
                ], 'guardrails' => ['daily_cap' => 5] + $guard, 'scope' => ['account_ids' => []], 'autopilot_allowlist' => []],
            ],
            'schedule-post' => [
                'name' => 'Draft a recurring weekly post',
                'description' => 'Every Wednesday morning, draft a fresh post for your team to review and schedule.',
                'definition' => ['trigger' => ['type' => 'schedule', 'config' => ['time' => '09:00', 'timezone' => 'UTC', 'weekdays' => [3]]], 'conditions' => [], 'actions' => [
                    ['type' => 'draft_post', 'config' => ['brand_id' => null, 'provider' => 'simulated', 'instructions' => 'Write a timely weekly tip in our brand voice.']],
                    ['type' => 'notify', 'config' => ['user_ids' => [], 'message' => 'Your scheduled draft post is ready to review and schedule.']],
                ], 'guardrails' => ['daily_cap' => 2] + $guard, 'scope' => ['account_ids' => []], 'autopilot_allowlist' => []],
            ],
            'repurpose-top-post' => [
                'name' => 'Repurpose published posts',
                'description' => 'After a post publishes, wait a day and draft a follow-up angle for review.',
                'definition' => ['trigger' => ['type' => 'post.published', 'config' => []], 'conditions' => [], 'actions' => [
                    ['type' => 'wait', 'config' => ['minutes' => 1440]],
                    ['type' => 'draft_post', 'config' => ['brand_id' => null, 'provider' => 'simulated', 'instructions' => 'Repurpose the published post into a fresh follow-up angle for a different format.']],
                    ['type' => 'notify', 'config' => ['user_ids' => [], 'message' => 'A repurposed follow-up draft is ready for review.']],
                ], 'guardrails' => ['daily_cap' => 5] + $guard, 'scope' => ['account_ids' => []], 'autopilot_allowlist' => []],
            ],
        ];
    }
}
