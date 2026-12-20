<?php

declare(strict_types=1);

namespace App\Modules\Automation\Application;

/**
 * Trigger, condition and action registry (E11-02, E17-01). Only triggers from sources AutoCanvas
 * verifies are offered. Event payloads are untrusted data and can't carry instructions.
 */
final class Catalog
{
    /** @var array<string, array{label: string, description: string, conversation: bool}> */
    public const TRIGGERS = [
        'manual' => ['label' => 'Run manually', 'description' => 'Someone presses Run.', 'conversation' => false],
        'schedule' => ['label' => 'On a schedule', 'description' => 'Daily or on chosen weekdays, at a set time.', 'conversation' => false],
        'comment.received' => ['label' => 'New comment', 'description' => 'A new comment arrives in the inbox from a connected account.', 'conversation' => true],
        'post.published' => ['label' => 'Post published', 'description' => 'AutoCanvas published a post to an account.', 'conversation' => false],
        'post.failed' => ['label' => 'Post failed', 'description' => 'A post couldn\'t be published.', 'conversation' => false],
        'keyword.detected' => ['label' => 'Keyword in the feed', 'description' => 'A followed feed or connected account collects a post containing your keywords.', 'conversation' => false],
        'webhook.received' => ['label' => 'Verified webhook', 'description' => 'An external system posts an HMAC-SHA256 signed event to this workflow.', 'conversation' => false],
        'website.release_deployed' => ['label' => 'Website release deployed', 'description' => 'A website release went live on its hosting provider.', 'conversation' => false],
        'website.form_submitted' => ['label' => 'Website form submitted', 'description' => 'A non-spam message arrived through a published website form.', 'conversation' => false],
        'gbp.review_received' => ['label' => 'Business review received', 'description' => 'A new review arrived for a managed location (read-only trigger; cannot modify profiles or send replies).', 'conversation' => false],
    ];

    /** @var array<string, array{label: string}> */
    public const CONDITIONS = [
        'text_contains' => ['label' => 'Text contains any of'],
        'text_not_contains' => ['label' => 'Text contains none of'],
        'account_in' => ['label' => 'Account is one of'],
    ];

    /**
     * external: affects something outside AutoCanvas (needs approval unless allowlisted under Autopilot).
     * permission: what the activator (and an approver) must hold. capability: re-checked on the account.
     *
     * @var array<string, array{label: string, description: string, external: bool, permission: list<string>, capability: string|null, conversation: bool, ai: bool}>
     */
    public const ACTIONS = [
        'notify' => ['label' => 'Notify people', 'description' => 'Sends an in-app notification to chosen people.', 'external' => false, 'permission' => ['workspace.view'], 'capability' => null, 'conversation' => false, 'ai' => false],
        'assign_inbox' => ['label' => 'Assign the conversation', 'description' => 'Assigns the comment\'s conversation to someone who handles the inbox.', 'external' => false, 'permission' => ['inbox.moderate'], 'capability' => null, 'conversation' => true, 'ai' => false],
        'draft_reply' => ['label' => 'Draft a reply with AI', 'description' => 'Writes a reply draft in the brand\'s voice. Uses credits; never sends.', 'external' => false, 'permission' => ['inbox.moderate', 'content.create'], 'capability' => null, 'conversation' => true, 'ai' => true],
        'send_reply' => ['label' => 'Send the drafted reply', 'description' => 'Posts the drafted reply publicly. Needs approval unless the owner allowlists it under Autopilot.', 'external' => true, 'permission' => ['inbox.moderate'], 'capability' => 'comments.reply', 'conversation' => true, 'ai' => false],
        'draft_post' => ['label' => 'Draft a post with AI', 'description' => 'Creates a draft post for a brand. Uses credits; still needs review before publishing.', 'external' => false, 'permission' => ['content.create'], 'capability' => null, 'conversation' => false, 'ai' => true],
        'create_report' => ['label' => 'Send a performance digest', 'description' => 'Notifies chosen people with the last 7 days of published posts and account numbers.', 'external' => false, 'permission' => ['analytics.view'], 'capability' => null, 'conversation' => false, 'ai' => false],
        'wait' => ['label' => 'Wait before continuing', 'description' => 'Pauses the run for a chosen number of minutes (1 to 10,080) before running the next step.', 'external' => false, 'permission' => ['workspace.view'], 'capability' => null, 'conversation' => false, 'ai' => false],
        'branch' => ['label' => 'Stop unless text matches', 'description' => 'Checks whether the event text contains any of your chosen words; skips remaining steps if not.', 'external' => false, 'permission' => ['workspace.view'], 'capability' => null, 'conversation' => false, 'ai' => false],
    ];

    public const MAX_ACTIONS = 8;

    /** @return array<string, mixed> */
    public static function describe(): array
    {
        return [
            'triggers' => array_map(fn ($k, $v) => ['key' => $k] + $v, array_keys(self::TRIGGERS), self::TRIGGERS),
            'conditions' => array_map(fn ($k, $v) => ['key' => $k] + $v, array_keys(self::CONDITIONS), self::CONDITIONS),
            'actions' => array_map(fn ($k, $v) => ['key' => $k] + $v, array_keys(self::ACTIONS), self::ACTIONS),
            'modes' => [
                ['key' => 'assistant', 'label' => 'Assistant', 'description' => 'Prepares and recommends. Every action that reaches outside AutoCanvas waits for a person.'],
                ['key' => 'copilot', 'label' => 'Copilot', 'description' => 'Runs routine internal steps itself; outside actions still need approval.'],
                ['key' => 'autopilot', 'label' => 'Autopilot', 'description' => 'May run outside actions you explicitly allowlist, within caps, quiet hours and budgets. Everything else waits for approval.'],
            ],
        ];
    }
}
