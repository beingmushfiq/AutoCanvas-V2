<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\User;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Media\Jobs\ProcessMediaAsset;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\Tenancy\Application\WorkspaceProvisioner;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Role;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\Tenancy\Domain\WorkspaceType;
use Illuminate\Support\Str;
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

/**
 * An organization workspace with a brand and two test-network accounts attached to it.
 *
 * @return array{owner: User, ws: Workspace, brand: string, business: string, creator: string}
 */
function publishingSetup($test, bool $selfApproval = true): array
{
    [$owner, $ws] = orgOwner();
    $ws->update(['allow_self_approval' => $selfApproval]);
    $brand = createBrand($test->actingAs($owner), $ws)['id'];
    connectTestNetwork($test, $owner, $ws, 'full', $brand);
    $accounts = SocialAccount::query()->where('workspace_id', $ws->id)->pluck('id', 'display_name');
    $test->actingAs($owner);

    return ['owner' => $owner, 'ws' => $ws, 'brand' => $brand, 'business' => $accounts['Test Business Page'], 'creator' => $accounts['Test Creator Profile']];
}

/** Creates a draft; returns the ContentItem JSON. */
function draftContent($test, array $s, array $overrides = []): array
{
    return $test->postJson("/api/v1/workspaces/{$s['ws']->id}/content", array_merge([
        'brand_id' => $s['brand'],
        'title' => 'Launch post',
        'text' => 'Fresh cold brew is here.',
        'destinations' => [['social_account_id' => $s['business']]],
    ], $overrides))->assertCreated()->json('data');
}

/** Draft -> approved; returns the ContentItem JSON. */
function approvedContent($test, array $s, array $overrides = []): array
{
    $item = draftContent($test, $s, $overrides);

    return $test->postJson("/api/v1/workspaces/{$s['ws']->id}/content/{$item['id']}/approve", ['version_id' => $item['current_version']['id']])
        ->assertOk()->json('data');
}

/** A processed, ready image in the workspace library. */
function readyMedia($test, $ws, string $bytes, string $mime = 'image/jpeg', string $rights = 'owned'): string
{
    $asset = new MediaAsset;
    $asset->id = (string) Str::uuid7();
    $asset->forceFill([
        'workspace_id' => $ws->id, 'storage_key' => MediaAsset::keyFor($ws->id, $asset->id),
        'filename' => 'photo.jpg', 'declared_mime' => $mime, 'size_bytes' => strlen($bytes), 'status' => 'processing', 'rights_status' => $rights,
    ])->save();
    $test->storage->uploadAs($asset->storage_key, $bytes);
    (new ProcessMediaAsset($asset->id))->handle($test->storage);

    return $asset->id;
}

/** A JPEG carrying an EXIF segment (APP1), as phone photos with GPS do. */
function jpegWithExif(): string
{
    $image = imagecreatetruecolor(40, 30);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0MM\0*\0\0\0\x08\0\0"; // minimal TIFF header, zero IFD entries
    $segment = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;

    return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
}
