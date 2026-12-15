<?php

declare(strict_types=1);

use App\Modules\Audit\Domain\AuditEvent;
use App\Modules\Automation\Domain\Workflow;

beforeEach(function (): void {
    $this->s = automationSetup($this);
    $this->base = "/api/v1/workspaces/{$this->s['ws']->id}/automation";
});

it('offers recipes and creates drafts from them in Assistant mode', function (): void {
    $catalog = $this->getJson("{$this->base}/catalog")->assertOk()->json('data');
    expect(collect($catalog['recipes'])->pluck('key'))->toContain('comment-triage', 'faq-replies', 'weekly-digest')
        ->and(collect($catalog['actions'])->firstWhere('key', 'send_reply')['external'])->toBeTrue();

    $wf = $this->postJson("{$this->base}/workflows", ['name' => 'Triage', 'recipe' => 'comment-triage'])->assertCreated()->json('data');
    expect($wf)->toMatchArray(['status' => 'draft', 'mode' => 'assistant', 'version' => 1]);

    // A recipe that replies can be saved without accounts, but not switched on until it has some.
    $faq = $this->postJson("{$this->base}/workflows", ['name' => 'FAQ', 'recipe' => 'faq-replies'])->assertCreated()->json('data');
    $this->postJson("{$this->base}/workflows/{$faq['id']}/activate", ['mode' => 'assistant'])
        ->assertStatus(422)->assertJsonPath('error.details.fields.0', null)->assertJsonStructure(['error' => ['details' => ['fields' => ['scope.account_ids']]]]);
    expect($this->getJson("{$this->base}/workflows/{$faq['id']}")->json('data.status'))->toBe('draft');
});

it('rejects definitions that make no sense or reach outside the workspace', function (array $definition, string $field): void {
    $this->postJson("{$this->base}/workflows", ['name' => 'Bad', 'definition' => $definition])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => [$field]]]]);
})->with([
    'send without a draft' => [['trigger' => ['type' => 'comment.received'], 'actions' => [['type' => 'send_reply']], 'scope' => ['account_ids' => []]], 'actions.0.type'],
    'conversation action on a schedule' => [['trigger' => ['type' => 'schedule', 'config' => ['time' => '09:00', 'timezone' => 'UTC', 'weekdays' => []]], 'actions' => [['type' => 'assign_inbox']]], 'actions.0.type'],
    'unknown trigger' => [['trigger' => ['type' => 'webhook.anything'], 'actions' => [['type' => 'notify']]], 'trigger.type'],
    'allowlisting an internal action' => [['trigger' => ['type' => 'manual'], 'actions' => [['type' => 'notify']], 'autopilot_allowlist' => ['notify']], 'autopilot_allowlist'],
    'foreign account' => [['trigger' => ['type' => 'manual'], 'actions' => [['type' => 'notify']], 'scope' => ['account_ids' => ['01900000-0000-7000-8000-000000000999']]], 'scope.account_ids'],
    'no actions' => [['trigger' => ['type' => 'manual'], 'actions' => []], 'actions'],
    'too many actions' => [['trigger' => ['type' => 'manual'], 'actions' => array_fill(0, 9, ['type' => 'notify'])], 'actions'],
]);

it('lets only owners and admins manage automations, and only they turn on Autopilot', function (): void {
    $editor = addMember($this->s['ws'], ['editor']);
    $wf = $this->postJson("{$this->base}/workflows", ['name' => 'Triage', 'recipe' => 'failed-post-alert'])->json('data');

    $this->actingAs($editor)->postJson("{$this->base}/workflows/{$wf['id']}/activate", ['mode' => 'copilot'])
        ->assertForbidden()->assertJsonPath('error.details.permission', 'automation.manage');
    $this->actingAs($this->s['owner'])->postJson("{$this->base}/workflows/{$wf['id']}/activate", ['mode' => 'autopilot'])->assertOk()->assertJsonPath('data.mode', 'autopilot');
    $this->actingAs($editor)->getJson($this->base)->assertOk(); // can see what runs
});

it('pauses an active workflow when its rules change, keeping the old version', function (): void {
    $wf = activeWorkflow($this, $this->s, ['trigger' => ['type' => 'manual'], 'actions' => [['type' => 'notify']]]);

    $updated = $this->patchJson("{$this->base}/workflows/{$wf['id']}", ['definition' => ['trigger' => ['type' => 'manual'], 'actions' => [['type' => 'notify'], ['type' => 'notify']]]])
        ->assertOk()->json('data');

    expect($updated)->toMatchArray(['status' => 'paused', 'version' => 2])
        ->and(Workflow::query()->findOrFail($wf['id'])->versions()->count())->toBe(2);
});

it('records activation in the audit log with the mode and allowlist', function (): void {
    activeWorkflow($this, $this->s, ['trigger' => ['type' => 'manual'], 'actions' => [['type' => 'notify']]], 'assistant');

    $event = AuditEvent::query()->where('action', 'automation.activated')->sole();
    expect($event->metadata)->toMatchArray(['mode' => 'assistant', 'version' => 1, 'autopilot_allowlist' => []]);
});
