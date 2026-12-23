<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Demo\Application\DemoWorkspaceBuilder;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\PermissionCatalog;
use App\Modules\Tenancy\Application\WorkspaceProvisioner;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Role;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * LOCAL DEVELOPMENT ONLY. Fictional demo accounts for trying the app:
 *
 *   owner@autocanvas.test   / local-demo-password  (owner of "Demo Studio")
 *   editor@autocanvas.test  / local-demo-password  (editor in "Demo Studio")
 *
 * "Demo Studio" is filled with the fictional Dhaka Roasters brand (DemoWorkspaceBuilder) so every
 * screen has something to show.
 *
 * Run with: php artisan db:seed. Refuses to run in production.
 */
class DatabaseSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'local-demo-password';

    public function run(WorkspaceProvisioner $provisioner, DemoWorkspaceBuilder $demo): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo seeder must never run in production.');
        }

        PermissionCatalog::sync();

        $owner = $this->demoUser('Demo Owner', 'owner@autocanvas.test', $provisioner);
        $editor = $this->demoUser('Demo Editor', 'editor@autocanvas.test', $provisioner);

        $studio = $provisioner->createOrganization($owner, ['name' => 'Demo Studio', 'organization_name' => 'Demo Studio Ltd']);

        $membership = WorkspaceMembership::query()->create([
            'workspace_id' => $studio->id,
            'user_id' => $editor->id,
            'status' => MembershipStatus::Active,
            'joined_at' => now(),
        ]);
        $membership->roles()->attach(Role::query()->whereNull('workspace_id')->where('key', 'editor')->value('id'));

        $demo->build($studio, $owner);
    }

    private function demoUser(string $name, string $email, WorkspaceProvisioner $provisioner): User
    {
        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => self::DEMO_PASSWORD,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->preference()->create(['theme_mode' => 'system']);
        $provisioner->createPersonal($user);

        return $user;
    }
}
