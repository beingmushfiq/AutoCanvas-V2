<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Organization;
use App\Modules\Tenancy\Domain\Role;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\Tenancy\Domain\WorkspaceType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WorkspaceProvisioner
{
    public function __construct(private readonly AuditLog $audit) {}

    public function createPersonal(User $user): Workspace
    {
        return DB::transaction(function () use ($user): Workspace {
            $workspace = Workspace::query()->create([
                'owner_user_id' => $user->id,
                'type' => WorkspaceType::Personal,
                'allow_self_approval' => true, // a person working alone approves their own posts
                'name' => Str::limit($user->name, 80, '').' (personal)',
                'slug' => self::slug('personal'),
                'timezone' => $user->timezone,
                'locale' => $user->locale,
            ]);
            $this->addOwner($workspace, $user);
            $this->audit->record('workspace.created', $workspace, $workspace, ['type' => 'personal'], $user);

            return $workspace;
        });
    }

    /**
     * @param  array{name: string, organization_name?: string|null, timezone?: string|null, locale?: string|null, currency?: string|null}  $data
     */
    public function createOrganization(User $user, array $data): Workspace
    {
        return DB::transaction(function () use ($user, $data): Workspace {
            $orgName = $data['organization_name'] ?? $data['name'];
            $organization = Organization::query()->create(['name' => $orgName, 'slug' => self::slug($orgName)]);

            $workspace = Workspace::query()->create([
                'organization_id' => $organization->id,
                'type' => WorkspaceType::Organization,
                'name' => $data['name'],
                'slug' => self::slug($data['name']),
                'timezone' => $data['timezone'] ?? $user->timezone,
                'locale' => $data['locale'] ?? $user->locale,
                'currency' => strtoupper($data['currency'] ?? 'USD'),
            ]);
            $this->addOwner($workspace, $user);
            $this->audit->record('workspace.created', $workspace, $workspace, ['type' => 'organization'], $user);

            return $workspace;
        });
    }

    /**
     * A client workspace under an agency: same organization, the agency pays, the creator owns it.
     *
     * @param  array<string, int>  $limits
     */
    public function createClient(User $user, Workspace $agency, string $name, array $limits, ?string $timezone): Workspace
    {
        return DB::transaction(function () use ($user, $agency, $name, $limits, $timezone): Workspace {
            $workspace = Workspace::query()->create([
                'organization_id' => $agency->organization_id,
                'type' => WorkspaceType::Client,
                'name' => $name,
                'slug' => self::slug($name),
                'timezone' => $timezone ?? $agency->timezone,
                'locale' => $agency->locale,
                'currency' => $agency->currency,
            ]);
            $workspace->forceFill(['parent_workspace_id' => $agency->id, 'client_limits' => $limits])->save();
            $this->addOwner($workspace, $user);
            $this->audit->record('workspace.created', $workspace, $workspace, ['type' => 'client', 'agency' => $agency->name], $user);

            return $workspace;
        });
    }

    private function addOwner(Workspace $workspace, User $user): void
    {
        $membership = WorkspaceMembership::query()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'status' => MembershipStatus::Active,
            'joined_at' => now(),
        ]);
        $owner = Role::query()->whereNull('workspace_id')->where('key', PermissionCatalog::OWNER)->firstOrFail();
        $membership->roles()->attach($owner->id);
    }

    private static function slug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'workspace', 100, '');

        return $base.'-'.Str::lower(Str::random(6));
    }
}
