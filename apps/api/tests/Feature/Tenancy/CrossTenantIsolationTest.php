<?php

declare(strict_types=1);

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\InvitationService;
use App\Modules\Tenancy\Application\WorkspaceAccess;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Invitation;
use Illuminate\Support\Facades\Notification;

/*
| E02-08: Tenant A must not be able to enumerate, read, modify, export or delete Tenant B's
| records by guessing or substituting IDs. Every workspace-scoped endpoint is listed here; add
| new endpoints to the dataset when they are created.
*/

beforeEach(function (): void {
    Notification::fake();
    [$this->alice, $this->alpha] = orgOwner(name: 'Alpha');
    [$this->bob, $this->beta] = orgOwner(name: 'Beta');
    $this->betaMember = membershipOf($this->bob, $this->beta);
    $ctx = new WorkspaceContext($this->beta, $this->betaMember->load('roles.permissions'), $this->bob);
    $this->betaInvite = app(InvitationService::class)->invite($ctx, 'guest@example.com', 'editor');
    $this->alphaMember = membershipOf($this->alice, $this->alpha);
    $this->betaBrand = createBrand($this->actingAs($this->bob), $this->beta, 'Beta Brand')['id'];
    $this->betaMedia = MediaAsset::query()->forceCreate([
        'workspace_id' => $this->beta->id, 'storage_key' => 'beta/1', 'filename' => 'b.png',
        'declared_mime' => 'image/png', 'size_bytes' => 10, 'status' => 'ready',
    ])->id;
    connectTestNetwork($this, $this->bob, $this->beta);
    $this->betaConnection = connectionOf($this->beta)->id;
    $this->betaAccount = SocialAccount::query()->where('connection_id', $this->betaConnection)->firstOrFail()->id;
});

dataset('workspace endpoints', [
    'show workspace' => ['GET', '/workspaces/{w}'],
    'update workspace' => ['PATCH', '/workspaces/{w}'],
    'list members' => ['GET', '/workspaces/{w}/members'],
    'change member roles' => ['PATCH', '/workspaces/{w}/members/{m}'],
    'remove member' => ['DELETE', '/workspaces/{w}/members/{m}'],
    'list invitations' => ['GET', '/workspaces/{w}/invitations'],
    'create invitation' => ['POST', '/workspaces/{w}/invitations'],
    'revoke invitation' => ['DELETE', '/workspaces/{w}/invitations/{i}'],
    'list roles' => ['GET', '/workspaces/{w}/roles'],
    'list audit events' => ['GET', '/workspaces/{w}/audit-events'],
    'list brands' => ['GET', '/workspaces/{w}/brands'],
    'create brand' => ['POST', '/workspaces/{w}/brands'],
    'show brand' => ['GET', '/workspaces/{w}/brands/{b}'],
    'update brand' => ['PATCH', '/workspaces/{w}/brands/{b}'],
    'list profile versions' => ['GET', '/workspaces/{w}/brands/{b}/profile/versions'],
    'save profile draft' => ['PUT', '/workspaces/{w}/brands/{b}/profile/draft'],
    'discard profile draft' => ['DELETE', '/workspaces/{w}/brands/{b}/profile/draft'],
    'approve profile draft' => ['POST', '/workspaces/{w}/brands/{b}/profile/draft/approve'],
    'list media' => ['GET', '/workspaces/{w}/media'],
    'start media upload' => ['POST', '/workspaces/{w}/media/uploads'],
    'show media' => ['GET', '/workspaces/{w}/media/{a}'],
    'update media' => ['PATCH', '/workspaces/{w}/media/{a}'],
    'delete media' => ['DELETE', '/workspaces/{w}/media/{a}'],
    'complete media upload' => ['POST', '/workspaces/{w}/media/{a}/complete'],
    'list providers' => ['GET', '/workspaces/{w}/integrations/providers'],
    'start authorization' => ['POST', '/workspaces/{w}/integrations/test_network/authorize'],
    'list connections' => ['GET', '/workspaces/{w}/connections'],
    'refresh connection' => ['POST', '/workspaces/{w}/connections/{c}/refresh'],
    'disconnect' => ['DELETE', '/workspaces/{w}/connections/{c}'],
    'list social accounts' => ['GET', '/workspaces/{w}/social-accounts'],
    'assign social account' => ['PATCH', '/workspaces/{w}/social-accounts/{s}'],
]);

$body = ['name' => 'Hacked', 'role_keys' => ['viewer'], 'email' => 'x@example.com', 'role_key' => 'viewer', 'revision' => 1, 'profile' => [], 'filename' => 'x.png', 'content_type' => 'image/png', 'size_bytes' => 10, 'brand_id' => null];

it('lets the workspace owner reach the same endpoint (positive control)', function (string $method, string $path) use ($body): void {
    // Guards against the isolation tests passing vacuously because the route itself 404s.
    $url = '/api/v1'.strtr($path, ['{w}' => $this->beta->id, '{m}' => addMemberForControl($this->beta), '{i}' => $this->betaInvite->id, '{b}' => $this->betaBrand, '{a}' => $this->betaMedia, '{c}' => $this->betaConnection, '{s}' => $this->betaAccount]);

    $status = $this->actingAs($this->bob)->json($method, $url, $body)->status();
    expect($status)->not->toBe(404)->and($status)->toBeLessThan(500);
})->with('workspace endpoints');

it('hides another tenant\'s workspace as not found', function (string $method, string $path) use ($body): void {
    $url = '/api/v1'.strtr($path, ['{w}' => $this->beta->id, '{m}' => $this->betaMember->id, '{i}' => $this->betaInvite->id, '{b}' => $this->betaBrand, '{a}' => $this->betaMedia, '{c}' => $this->betaConnection, '{s}' => $this->betaAccount]);

    $this->actingAs($this->alice)->json($method, $url, $body)
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
})->with('workspace endpoints');

it('does not resolve another tenant\'s child IDs under one\'s own workspace', function (string $method, string $path) use ($body): void {
    if (! preg_match('/\{[mibacs]\}/', $path)) {
        expect(true)->toBeTrue(); // only child-resource routes apply

        return;
    }
    $url = '/api/v1'.strtr($path, ['{w}' => $this->alpha->id, '{m}' => $this->betaMember->id, '{i}' => $this->betaInvite->id, '{b}' => $this->betaBrand, '{a}' => $this->betaMedia, '{c}' => $this->betaConnection, '{s}' => $this->betaAccount]);

    $this->actingAs($this->alice)->json($method, $url, $body)->assertNotFound();
})->with('workspace endpoints');

it('leaves the other tenant\'s data untouched after the attempts', function () use ($body): void {
    foreach (['PATCH', 'DELETE'] as $method) {
        $this->actingAs($this->alice)->json($method, "/api/v1/workspaces/{$this->beta->id}/members/{$this->betaMember->id}", $body);
    }
    $this->actingAs($this->alice)->deleteJson("/api/v1/workspaces/{$this->alpha->id}/invitations/{$this->betaInvite->id}");

    expect($this->beta->fresh()?->name)->toBe('Beta')
        ->and(membershipOf($this->bob, $this->beta)->roleKeys())->toBe(['owner'])
        ->and(Invitation::query()->findOrFail($this->betaInvite->id)->isPending())->toBeTrue();
});

it('lists only the caller\'s own workspaces', function (): void {
    $this->actingAs($this->alice)->getJson('/api/v1/workspaces')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->alpha->id);
});

it('treats a suspended membership as no access', function (): void {
    $member = addMember($this->beta, ['admin'], twoFactor: true);
    membershipOf($member, $this->beta)->update(['status' => 'suspended']);

    $this->actingAs($member)->getJson("/api/v1/workspaces/{$this->beta->id}")->assertNotFound();
    expect(app(WorkspaceAccess::class)->activeMembership($member, $this->beta))->toBeNull();
});

it('rejects malformed workspace IDs as not found', function (): void {
    $this->actingAs($this->alice)->getJson('/api/v1/workspaces/not-a-uuid')->assertNotFound();
});

it('keeps audit events per workspace', function (): void {
    app(AuditLog::class)->record('test.beta_only', $this->beta);

    $actions = collect($this->actingAs($this->alice)->getJson("/api/v1/workspaces/{$this->alpha->id}/audit-events")->json('data'))->pluck('action');
    expect($actions)->not->toContain('test.beta_only')->and($actions)->toContain('workspace.created');
});

function addMemberForControl($workspace): string
{
    return membershipOf(addMember($workspace, ['viewer']), $workspace)->id;
}
