<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\User;

it('lets organization admins without two-factor read but not change anything', function (): void {
    [, $workspace] = orgOwner();
    $admin = addMember($workspace, ['admin'], twoFactor: false);

    $this->actingAs($admin)->getJson("/api/v1/workspaces/{$workspace->id}")
        ->assertOk()
        ->assertJsonPath('data.membership.mfa_satisfied', false);

    $this->patchJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'X'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'mfa.required');
});

it('allows the same admin once two-factor is on', function (): void {
    [, $workspace] = orgOwner();
    $admin = addMember($workspace, ['admin'], twoFactor: true);

    $this->actingAs($admin)->patchJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'Renamed'])->assertOk();
});

it('does not require two-factor in a personal workspace', function (): void {
    $user = User::factory()->create();
    $personal = personalWorkspaceOf($user);

    $this->actingAs($user)->patchJson("/api/v1/workspaces/{$personal->id}", ['name' => 'Mine'])->assertOk();
});

it('applies a workspace-wide two-factor requirement to every member', function (): void {
    [, $workspace] = orgOwner();
    $workspace->update(['mfa_required' => true]);
    $editor = addMember($workspace, ['editor']);

    $this->actingAs($editor)->deleteJson("/api/v1/workspaces/{$workspace->id}/members/".membershipOf($editor, $workspace)->id)
        ->assertForbidden()
        ->assertJsonPath('error.code', 'mfa.required');
});
