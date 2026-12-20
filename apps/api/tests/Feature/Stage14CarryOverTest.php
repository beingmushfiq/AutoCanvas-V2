<?php

declare(strict_types=1);

use App\Modules\Automation\Application\Recipes;
use App\Modules\Automation\Application\RunExecutor;
use App\Modules\Automation\Domain\Workflow;
use App\Modules\Automation\Domain\WorkflowRun;
use App\Modules\Collaboration\Notifications\TaskAssignedNotification;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use Illuminate\Support\Facades\Notification;

it('manages custom role templates, prevents system role edits and blocks privilege escalation', function (): void {
    [$owner, $ws] = orgOwner();
    $admin = addMember($ws, ['admin'], twoFactor: true);

    $role = $this->actingAs($owner)->postJson("/api/v1/workspaces/{$ws->id}/roles", [
        'name' => 'Brand Analyst',
        'description' => 'Reads analytics and brands',
        'permissions' => ['workspace.view', 'brand.view', 'analytics.view'],
    ])->assertCreated()->json('data');
    expect($role['is_system'])->toBeFalse()->and($role['permissions'])->toContain('analytics.view');

    $this->actingAs($owner)->patchJson("/api/v1/workspaces/{$ws->id}/roles/{$role['key']}", [
        'name' => 'Senior Analyst',
        'permissions' => ['workspace.view', 'brand.view', 'analytics.view', 'analytics.export'],
    ])->assertOk()->assertJsonPath('data.name', 'Senior Analyst');

    // System roles cannot be modified or deleted.
    $this->actingAs($owner)->patchJson("/api/v1/workspaces/{$ws->id}/roles/viewer", ['name' => 'Hack'])->assertNotFound();
    $this->actingAs($owner)->deleteJson("/api/v1/workspaces/{$ws->id}/roles/viewer")->assertNotFound();

    // Admin without billing.manage cannot create a role granting billing.manage.
    $this->actingAs($admin)->postJson("/api/v1/workspaces/{$ws->id}/roles", [
        'name' => 'Escalated Role',
        'permissions' => ['workspace.view', 'billing.manage'],
    ])->assertForbidden();

    // Assigning the custom role blocks deletion with 409 until reassigned.
    $member = addMember($ws, ['viewer']);
    $membership = membershipOf($member, $ws);
    $this->actingAs($owner)->patchJson("/api/v1/workspaces/{$ws->id}/members/{$membership->id}", [
        'role_keys' => [$role['key']],
    ])->assertOk();
    $this->actingAs($owner)->deleteJson("/api/v1/workspaces/{$ws->id}/roles/{$role['key']}")->assertStatus(409);

    $this->actingAs($owner)->patchJson("/api/v1/workspaces/{$ws->id}/members/{$membership->id}", [
        'role_keys' => ['viewer'],
    ])->assertOk();
    $this->actingAs($owner)->deleteJson("/api/v1/workspaces/{$ws->id}/roles/{$role['key']}")->assertNoContent();
});

it('scopes member access to specific brands when configured', function (): void {
    [$owner, $ws] = orgOwner();
    $brandA = createBrand($this->actingAs($owner), $ws, 'Brand A')['id'];
    $brandB = createBrand($this->actingAs($owner), $ws, 'Brand B')['id'];
    $editor = addMember($ws, ['editor']);
    $membership = membershipOf($editor, $ws);

    $this->actingAs($owner)->patchJson("/api/v1/workspaces/{$ws->id}/members/{$membership->id}", [
        'role_keys' => ['editor'],
        'brand_ids' => [$brandA],
    ])->assertOk()->assertJsonPath('data.brand_ids', [$brandA]);

    $ctx = new WorkspaceContext($ws, $membership->fresh(['roles.permissions', 'brands']), $editor);
    expect($ctx->canAccessBrand($brandA))->toBeTrue()
        ->and($ctx->canAccessBrand($brandB))->toBeFalse();
});

it('supports workspace tasks CRUD and notifies assignees', function (): void {
    Notification::fake();
    [$owner, $ws] = orgOwner();
    $teammate = addMember($ws, ['editor']);

    $task = $this->actingAs($owner)->postJson("/api/v1/workspaces/{$ws->id}/tasks", [
        'title' => 'Review Q1 launch thread',
        'priority' => 'high',
        'assigned_to' => $teammate->id,
    ])->assertCreated()->json('data');
    Notification::assertSentTo($teammate, TaskAssignedNotification::class);

    $this->actingAs($owner)->patchJson("/api/v1/workspaces/{$ws->id}/tasks/{$task['id']}", [
        'status' => 'done',
    ])->assertOk()->assertJsonPath('data.status', 'done');

    $this->actingAs($owner)->getJson("/api/v1/workspaces/{$ws->id}/tasks?status=done")
        ->assertOk()->assertJsonCount(1, 'data');

    $this->actingAs($owner)->deleteJson("/api/v1/workspaces/{$ws->id}/tasks/{$task['id']}")->assertNoContent();
});

it('supports inbox saved replies and contributor draft-then-approve workflow', function (): void {
    [$owner, $ws] = orgOwner();
    $contributor = addMember($ws, ['contributor']);
    connectTestNetwork($this, $owner, $ws);
    $account = SocialAccount::query()->where('workspace_id', $ws->id)->firstOrFail();
    $conv = InboxConversation::query()->create([
        'workspace_id' => $ws->id, 'social_account_id' => $account->id,
        'external_id' => 'c-s14', 'author_name' => 'Customer', 'last_message_at' => now(),
    ]);

    $saved = $this->actingAs($owner)->postJson("/api/v1/workspaces/{$ws->id}/inbox/saved-replies", [
        'title' => 'Shipping hours',
        'shortcut' => 'ship',
        'body' => 'We ship orders within 24 hours on business days.',
    ])->assertCreated()->json('data');

    // Contributors can read saved replies and submit drafts for approval, but cannot send directly.
    $this->actingAs($contributor)->getJson("/api/v1/workspaces/{$ws->id}/inbox/saved-replies")
        ->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($contributor)->postJson("/api/v1/workspaces/{$ws->id}/inbox/{$conv->id}/submit-draft", [
        'body' => 'Thanks for asking! We ship within 24 hours.',
    ])->assertOk()->assertJsonPath('data.pending_draft.body', 'Thanks for asking! We ship within 24 hours.');
    $this->actingAs($contributor)->postJson("/api/v1/workspaces/{$ws->id}/inbox/{$conv->id}/reply", [
        'body' => 'Trying to send directly',
    ])->assertForbidden();

    $this->actingAs($owner)->deleteJson("/api/v1/workspaces/{$ws->id}/inbox/saved-replies/{$saved['id']}")->assertNoContent();
});

it('generates evidence-grounded AI analytics insights', function (): void {
    [$owner, $ws] = orgOwner();
    $brandId = approvedBrand($this->actingAs($owner), $ws, 'Insight Brand');
    $res = $this->actingAs($owner)->postJson("/api/v1/workspaces/{$ws->id}/analytics/insights", [
        'brand_id' => $brandId,
        'provider' => 'simulated',
        'billing_mode' => 'auto',
    ])->assertStatus(202)->json('data');

    $gen = $this->actingAs($owner)->getJson("/api/v1/workspaces/{$ws->id}/ai/generations/{$res['generation_id']}")
        ->assertOk()->json('data');
    expect($gen['task_type'])->toBe('analytics_insight')
        ->and($gen['outputs'][0]['text'])->toContain('not summed across platforms');
});

it('supports webhook.received HMAC verification, wait/branch steps and new recipes', function (): void {
    expect(Recipes::all())->toHaveKeys(['schedule-post', 'repurpose-top-post']);
    [$owner, $ws] = orgOwner();

    $wf = $this->actingAs($owner)->postJson("/api/v1/workspaces/{$ws->id}/automation/workflows", [
        'name' => 'Signed Webhook Flow',
        'definition' => [
            'trigger' => ['type' => 'webhook.received'],
            'actions' => [
                ['type' => 'branch', 'config' => ['values' => ['urgent']]],
                ['type' => 'wait', 'config' => ['minutes' => 15]],
                ['type' => 'notify', 'config' => ['message' => 'Urgent webhook arrived']],
            ],
        ],
    ])->assertCreated()->json('data');

    $this->actingAs($owner)->postJson("/api/v1/workspaces/{$ws->id}/automation/workflows/{$wf['id']}/activate", [
        'mode' => 'copilot',
    ])->assertOk();

    $secret = $this->actingAs($owner)->postJson("/api/v1/workspaces/{$ws->id}/automation/workflows/{$wf['id']}/webhook-secret")
        ->assertOk()->json('data.secret');

    $payload = json_encode(['title' => 'Ping', 'text' => 'normal update']);
    $this->postJson("/api/v1/automation/webhooks/{$wf['id']}", json_decode((string) $payload, true), [
        'X-AutoCanvas-Signature' => 'bad-sig',
    ])->assertStatus(401);

    $sig = hash_hmac('sha256', (string) $payload, (string) $secret);
    $this->call('POST', "/api/v1/automation/webhooks/{$wf['id']}", [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_AUTOCANVAS_SIGNATURE' => $sig,
        'HTTP_X_WEBHOOK_ID' => 'evt-1',
    ], (string) $payload)->assertStatus(202);

    $run = WorkflowRun::query()->where('workflow_id', $wf['id'])->firstOrFail();
    app(RunExecutor::class)->execute($run->refresh());
    expect($run->refresh()->status)->toBe('completed')
        ->and($run->summary)->toContain('branch condition did not match');
    expect(Workflow::query()->findOrFail($wf['id'])->toArray())->not->toHaveKey('webhook_secret_encrypted');
});
