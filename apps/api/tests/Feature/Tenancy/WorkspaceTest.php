<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\PermissionCatalog;
use App\Modules\Tenancy\Domain\Permission;
use App\Modules\Tenancy\Domain\Role;

it('creates an organization workspace with the caller as owner', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/workspaces', ['name' => 'Northwind Studio', 'currency' => 'bdt', 'timezone' => 'Asia/Dhaka'])
        ->assertCreated()
        ->assertJsonPath('data.type', 'organization')
        ->assertJsonPath('data.currency', 'BDT')
        ->assertJsonPath('data.organization.name', 'Northwind Studio')
        ->assertJsonPath('data.membership.role_keys', ['owner'])
        ->assertJsonPath('data.membership.permissions', collect(array_keys(PermissionCatalog::PERMISSIONS))->sort()->values()->all());
});

it('requires a verified email to create an organization', function (): void {
    $this->actingAs(User::factory()->unverified()->create())
        ->postJson('/api/v1/workspaces', ['name' => 'Nope'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'auth.email_unverified');
});

it('lets members with workspace.manage change settings and audits the change', function (): void {
    [$owner, $workspace] = orgOwner();

    $this->actingAs($owner)->patchJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'Renamed', 'timezone' => 'Asia/Dhaka'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed');

    $event = $this->getJson("/api/v1/workspaces/{$workspace->id}/audit-events")->json('data.0');
    expect($event['action'])->toBe('workspace.updated')
        ->and($event['metadata']['changes']['name']['to'])->toBe('Renamed');
});

it('refuses settings changes without workspace.manage', function (): void {
    [, $workspace] = orgOwner();
    $editor = addMember($workspace, ['editor']);

    $this->actingAs($editor)->getJson("/api/v1/workspaces/{$workspace->id}")->assertOk();
    $this->actingAs($editor)->patchJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'Mine now'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'permission.denied')
        ->assertJsonPath('error.details.permission', 'workspace.manage');
});

it('only allows requiring two-factor for everyone in organizations, by a member who has it', function (): void {
    $user = User::factory()->create();
    $personal = personalWorkspaceOf($user);
    $this->actingAs($user)->patchJson("/api/v1/workspaces/{$personal->id}", ['mfa_required' => true])
        ->assertStatus(422)->assertJsonPath('error.code', 'workspace.mfa_requires_organization');

    [$owner, $workspace] = orgOwner(twoFactor: true);
    $this->actingAs($owner)->patchJson("/api/v1/workspaces/{$workspace->id}", ['mfa_required' => true])
        ->assertOk()->assertJsonPath('data.mfa_required', true);
});

it('lists system roles with their permissions', function (): void {
    [$owner, $workspace] = orgOwner();

    $this->actingAs($owner)->getJson("/api/v1/workspaces/{$workspace->id}/roles")
        ->assertOk()
        ->assertJsonCount(6, 'data')
        ->assertJsonPath('data.0.key', 'owner')
        ->assertJsonPath('data.4.key', 'viewer')
        ->assertJsonPath('data.4.permissions', ['ads.reports.view', 'ads.view', 'analytics.view', 'brand.view', 'crm.view', 'workspace.view'])
        ->assertJsonPath('data.5.key', 'creator')
        ->assertJsonPath('data.5.permissions', ['ugc.submit']);
});

it('keeps the permission catalog in sync idempotently', function (): void {
    PermissionCatalog::sync();
    PermissionCatalog::sync();

    expect(Role::query()->whereNull('workspace_id')->count())->toBe(6)
        ->and(Permission::query()->count())->toBe(count(PermissionCatalog::PERMISSIONS));
});
