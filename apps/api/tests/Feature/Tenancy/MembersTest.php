<?php

declare(strict_types=1);

use App\Modules\Audit\Domain\AuditEvent;

function memberUrl($workspace, $user): string
{
    return "/api/v1/workspaces/{$workspace->id}/members/".membershipOf($user, $workspace)->id;
}

it('lists members with roles, most privileged first', function (): void {
    [$owner, $workspace] = orgOwner();
    addMember($workspace, ['viewer']);
    addMember($workspace, ['admin'], twoFactor: true);

    $response = $this->actingAs($owner)->getJson("/api/v1/workspaces/{$workspace->id}/members")->assertOk()->assertJsonCount(3, 'data');
    expect(collect($response->json('data'))->pluck('role_keys.0')->all())->toBe(['owner', 'admin', 'viewer']);
    expect($response->json('data.0.is_current_user'))->toBeTrue();
});

it('lets an admin change a member\'s roles and audits it', function (): void {
    [, $workspace] = orgOwner();
    $admin = addMember($workspace, ['admin'], twoFactor: true);
    $editor = addMember($workspace, ['editor']);

    $this->actingAs($admin)->patchJson(memberUrl($workspace, $editor), ['role_keys' => ['viewer']])
        ->assertOk()->assertJsonPath('data.role_keys', ['viewer']);

    $event = AuditEvent::query()->where('action', 'member.roles_changed')->firstOrFail();
    expect($event->metadata)->toMatchArray(['from' => ['editor'], 'to' => ['viewer']]);
});

it('stops members changing their own roles', function (): void {
    [$owner, $workspace] = orgOwner();

    $this->actingAs($owner)->patchJson(memberUrl($workspace, $owner), ['role_keys' => ['viewer']])
        ->assertForbidden()->assertJsonPath('error.code', 'member.cannot_change_own_roles');
});

it('only lets owners grant or remove the owner role', function (): void {
    [$owner, $workspace] = orgOwner();
    $admin = addMember($workspace, ['admin'], twoFactor: true);
    $editor = addMember($workspace, ['editor']);

    $this->actingAs($admin)->patchJson(memberUrl($workspace, $editor), ['role_keys' => ['owner']])
        ->assertForbidden()->assertJsonPath('error.code', 'member.owner_required');
    $this->actingAs($admin)->patchJson(memberUrl($workspace, $owner), ['role_keys' => ['viewer']])
        ->assertForbidden()->assertJsonPath('error.code', 'member.owner_required');

    $this->actingAs($owner)->patchJson(memberUrl($workspace, $editor), ['role_keys' => ['owner']])->assertOk();
});

it('always keeps at least one owner', function (): void {
    [$owner, $workspace] = orgOwner();
    $second = addMember($workspace, ['owner'], twoFactor: true);

    // Demoting one of two owners is fine...
    $this->actingAs($second)->patchJson(memberUrl($workspace, $owner), ['role_keys' => ['admin']])->assertOk();
    // ...but the last owner cannot leave or be removed.
    $this->actingAs($second)->deleteJson(memberUrl($workspace, $second))
        ->assertStatus(409)->assertJsonPath('error.code', 'member.last_owner');
});

it('rejects roles that do not exist', function (): void {
    [$owner, $workspace] = orgOwner();
    $editor = addMember($workspace, ['editor']);

    $this->actingAs($owner)->patchJson(memberUrl($workspace, $editor), ['role_keys' => ['superuser']])
        ->assertStatus(422)->assertJsonPath('error.code', 'member.unknown_role');
});

it('lets admins remove members but not owners, and anyone leave', function (): void {
    [$owner, $workspace] = orgOwner();
    $admin = addMember($workspace, ['admin'], twoFactor: true);
    $editor = addMember($workspace, ['editor']);
    $viewer = addMember($workspace, ['viewer']);

    $this->actingAs($editor)->deleteJson(memberUrl($workspace, $viewer))
        ->assertForbidden()->assertJsonPath('error.code', 'permission.denied');
    $this->actingAs($admin)->deleteJson(memberUrl($workspace, $owner))
        ->assertForbidden()->assertJsonPath('error.code', 'member.owner_required');
    $this->actingAs($admin)->deleteJson(memberUrl($workspace, $editor))->assertNoContent();
    $this->actingAs($viewer)->deleteJson(memberUrl($workspace, $viewer))->assertNoContent();

    expect(AuditEvent::query()->whereIn('action', ['member.removed', 'member.left'])->pluck('action')->sort()->values()->all())
        ->toBe(['member.left', 'member.removed']);
});

it('removes access immediately after removal', function (): void {
    [$owner, $workspace] = orgOwner();
    $editor = addMember($workspace, ['editor']);

    $this->actingAs($owner)->deleteJson(memberUrl($workspace, $editor))->assertNoContent();
    $this->actingAs($editor)->getJson("/api/v1/workspaces/{$workspace->id}")->assertNotFound();
});
