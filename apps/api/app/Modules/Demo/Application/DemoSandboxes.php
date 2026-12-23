<?php

declare(strict_types=1);

namespace App\Modules\Demo\Application;

use App\Modules\Ai\Domain\AiGenerationJob;
use App\Modules\Content\Domain\ContentApproval;
use App\Modules\Demo\Domain\DemoSandbox;
use App\Modules\Identity\Domain\User;
use App\Modules\Inbox\Domain\InboxMessage;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\Tenancy\Application\WorkspaceProvisioner;
use App\Modules\Tenancy\Domain\Organization;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Creates, reports on and removes live demo sandboxes (D-235). */
final class DemoSandboxes
{
    /** The checklist the sandbox guides a visitor through, in order. */
    public const TASKS = ['draft_ai', 'schedule', 'approve', 'reply'];

    public function __construct(
        private readonly WorkspaceProvisioner $provisioner,
        private readonly DemoWorkspaceBuilder $builder,
    ) {}

    public function create(string $ip, string $locale): DemoSandbox
    {
        if (! (bool) config('demo.enabled')) {
            throw new ApiException('demo.disabled', 'The live demo isn\'t available right now.', 404);
        }
        $ipHash = hash_hmac('sha256', 'demo-ip:'.$ip, (string) config('app.key'));
        if (DemoSandbox::query()->where('ip_hash', $ipHash)->where('created_at', '>', now()->subDay())->count() >= (int) config('demo.per_ip_per_day')) {
            throw new ApiException('demo.limit_reached', 'You\'ve started the demo a few times today. Create a free account to keep going, or try again tomorrow.', 429);
        }
        if (DemoSandbox::query()->where('expires_at', '>', now())->count() >= (int) config('demo.max_live')) {
            throw new ApiException('demo.busy', 'The demo is busy right now. Try again in a few minutes.', 503);
        }

        $locale = in_array($locale, ['en', 'bn'], true) ? $locale : 'en';
        $expires = now()->addHours((int) config('demo.ttl_hours'));
        $user = User::query()->create([
            'name' => $locale === 'bn' ? 'ডেমো ভিজিটর' : 'Demo visitor',
            'email' => 'visitor-'.Str::lower(Str::random(20)).'@demo.autocanvas.invalid',
            // Nobody can sign in with this: the visitor is signed in once, by this request.
            'password' => Str::random(64),
            'locale' => $locale,
            'timezone' => 'Asia/Dhaka',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->preference()->create(['theme_mode' => 'light']);

        try {
            $workspace = $this->provisioner->createOrganization($user, [
                'name' => 'Dhaka Roasters',
                'organization_name' => 'Dhaka Roasters (demo)',
                'timezone' => 'Asia/Dhaka',
                'locale' => $locale,
                'currency' => 'BDT',
            ]);
            $workspace->forceFill(['demo_expires_at' => $expires, 'mfa_required' => false])->save();
            $sandbox = DemoSandbox::query()->create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'ip_hash' => $ipHash,
                'locale' => $locale, 'expires_at' => $expires,
            ]);
            $this->builder->build($workspace, $user, $locale);
            $sandbox->update(['ready_at' => now()]);
        } catch (Throwable $e) {
            // The user is brand new, so every workspace they belong to is this half-made sandbox.
            $this->removeUserAndWorkspaces($user, onlyDemo: false);
            throw $e;
        }

        return $sandbox;
    }

    /**
     * What the visitor has done since the sandbox was ready.
     *
     * @return array{tasks: list<array{key: string, done: bool}>, expires_at: string}
     */
    public function progress(Workspace $workspace): array
    {
        $sandbox = DemoSandbox::query()->where('workspace_id', $workspace->id)->first()
            ?? throw new ApiException('demo.not_a_sandbox', 'This isn\'t a demo workspace.', 409);
        $since = $sandbox->ready_at ?? $sandbox->created_at;
        $done = [
            'draft_ai' => AiGenerationJob::query()->where('workspace_id', $workspace->id)->where('created_at', '>', $since)->exists(),
            'schedule' => PublishingDestination::query()->where('workspace_id', $workspace->id)->where('created_at', '>', $since)->exists(),
            'approve' => ContentApproval::query()->where('workspace_id', $workspace->id)->where('status', 'approved')->where('decided_at', '>', $since)->exists(),
            'reply' => InboxMessage::query()->where('workspace_id', $workspace->id)->where('direction', 'out')->where('created_at', '>', $since)->exists(),
        ];

        return [
            'tasks' => array_map(fn (string $key): array => ['key' => $key, 'done' => $done[$key]], self::TASKS),
            'expires_at' => $sandbox->expires_at->toIso8601String(),
        ];
    }

    /** Deletes every expired sandbox: its workspace (and everything in it), user and organization. */
    public function pruneExpired(): int
    {
        $count = 0;
        DemoSandbox::query()->where('expires_at', '<=', now())->with('user')->chunkById(50, function ($sandboxes) use (&$count): void {
            foreach ($sandboxes as $sandbox) {
                /** @var DemoSandbox $sandbox */
                try {
                    $this->removeUserAndWorkspaces($sandbox->user);
                    $count++;
                } catch (Throwable $e) {
                    Log::warning('demo.prune_failed', ['sandbox' => $sandbox->id, 'error' => $e->getMessage()]);
                }
            }
        });

        return $count;
    }

    private function removeUserAndWorkspaces(User $user, bool $onlyDemo = true): void
    {
        DB::transaction(function () use ($user, $onlyDemo): void {
            $workspaces = Workspace::query()->whereHas('memberships', fn ($q) => $q->where('user_id', $user->id))
                ->when($onlyDemo, fn ($q) => $q->whereNotNull('demo_expires_at'))->get();
            foreach ($workspaces as $workspace) {
                $organizationId = $workspace->organization_id;
                DemoSandbox::query()->where('workspace_id', $workspace->id)->delete();
                $workspace->delete();
                if ($organizationId !== null && ! Workspace::query()->where('organization_id', $organizationId)->exists()) {
                    Organization::query()->whereKey($organizationId)->delete();
                }
            }
            $user->delete();
        });
    }
}
