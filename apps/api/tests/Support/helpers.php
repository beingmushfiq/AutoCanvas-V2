<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\User;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\Tenancy\Application\WorkspaceProvisioner;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Role;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\Tenancy\Domain\WorkspaceType;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/** A verified user (optionally with two-factor) who owns a new organization workspace. */
function orgOwner(bool $twoFactor = true, string $name = 'Acme'): array
{
    $factory = User::factory();
    $user = ($twoFactor ? $factory->withTwoFactor() : $factory)->create();
    $workspace = app(WorkspaceProvisioner::class)->createOrganization($user, ['name' => $name]);

    return [$user, $workspace];
}

function personalWorkspaceOf(User $user): Workspace
{
    return Workspace::query()->where('owner_user_id', $user->id)->where('type', WorkspaceType::Personal)->first()
        ?? app(WorkspaceProvisioner::class)->createPersonal($user);
}

/** Adds a member with the given system roles; returns the user. */
function addMember(Workspace $workspace, array $roles, bool $twoFactor = false, ?User $user = null): User
{
    $user ??= ($twoFactor ? User::factory()->withTwoFactor() : User::factory())->create();
    $membership = WorkspaceMembership::query()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'status' => MembershipStatus::Active,
        'joined_at' => now(),
    ]);
    $membership->roles()->attach(Role::query()->whereNull('workspace_id')->whereIn('key', $roles)->pluck('id'));

    return $user;
}

function membershipOf(User $user, Workspace $workspace): WorkspaceMembership
{
    return WorkspaceMembership::query()->where('user_id', $user->id)->where('workspace_id', $workspace->id)->firstOrFail();
}

function currentTotp(): string
{
    return (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP');
}

/** A real PNG of the given size, generated in memory. */
function pngBytes(int $width = 64, int $height = 48): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 56, 92, 229));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

function createBrand($test, $workspace, string $name = 'Northwind Coffee'): array
{
    return $test->postJson("/api/v1/workspaces/{$workspace->id}/brands", ['name' => $name])->assertCreated()->json('data');
}

/**
 * Runs the real OAuth flow against the test network: start, "consent" with a scenario (the code
 * carries the PKCE challenge, as the consent page does), then the browser callback.
 *
 * @return array{response: TestResponse, state: string, code: string}
 */
function connectTestNetwork($test, $user, $workspace, string $scenario = 'full', ?string $brandId = null): array
{
    $start = $test->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/integrations/test_network/authorize", array_filter(['brand_id' => $brandId]))
        ->assertOk();
    parse_str((string) parse_url($start->json('authorization_url'), PHP_URL_QUERY), $q);
    $code = "tn.{$scenario}.{$q['code_challenge']}";

    return ['response' => $test->get('/api/v1/oauth/test_network/callback?'.http_build_query(['state' => $q['state'], 'code' => $code])), 'state' => $q['state'], 'code' => $code];
}

function connectionOf($workspace): SocialConnection
{
    return SocialConnection::query()->where('workspace_id', $workspace->id)->latest()->firstOrFail();
}
