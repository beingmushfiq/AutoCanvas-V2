<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Invitation;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Role;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\Tenancy\Notifications\InvitationAcceptedNotification;
use App\Modules\Tenancy\Notifications\WorkspaceInvitationNotification;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final class InvitationService
{
    public const TTL_DAYS = 7;

    public function __construct(private readonly AuditLog $audit, private readonly Entitlements $entitlements) {}

    public function invite(WorkspaceContext $ctx, string $email, string $roleKey): Invitation
    {
        $email = Str::lower(trim($email));
        $role = Role::query()->assignableIn($ctx->workspace)->where('key', $roleKey)->first();
        if (! $role) {
            throw new ApiException('member.unknown_role', 'This role does not exist in this workspace.', 422, [
                'fields' => ['role_key' => ['Choose a role from this workspace.']],
            ]);
        }
        if ($role->key === PermissionCatalog::OWNER && ! $ctx->isOwner()) {
            throw new ApiException('member.owner_required', 'Only owners can invite another owner.', 403);
        }

        $alreadyMember = WorkspaceMembership::query()
            ->where('workspace_id', $ctx->workspace->id)
            ->whereHas('user', fn ($q) => $q->where('email', $email))
            ->exists();
        if ($alreadyMember) {
            throw new ApiException('invitation.already_member', 'This person is already a member of the workspace.', 409);
        }

        $token = Str::random(48);

        $invitation = DB::transaction(function () use ($ctx, $email, $role, $token): Invitation {
            // Re-inviting replaces any pending invitation for the same address.
            Invitation::query()->where('workspace_id', $ctx->workspace->id)->where('email', $email)
                ->pending()->update(['revoked_at' => now()]);
            // Members and pending invitations both take a seat.
            if ($role->key !== 'creator') { // invited creators don't take team seats
                $this->entitlements->ensure($ctx->workspace, 'seats');
            }

            $invitation = Invitation::query()->create([
                'workspace_id' => $ctx->workspace->id,
                'email' => $email,
                'role_id' => $role->id,
                'invited_by' => $ctx->user->id,
                'token_hash' => Invitation::hashToken($token),
                'expires_at' => now()->addDays(self::TTL_DAYS),
            ]);
            $this->audit->record('invitation.created', $ctx->workspace, $invitation, ['email' => $email, 'role' => $role->key]);

            return $invitation;
        });

        $notification = new WorkspaceInvitationNotification($ctx->workspace->name, $ctx->user->name, $role->name, $token);
        $existing = User::query()->where('email', $email)->first();
        $existing ? $existing->notify($notification) : Notification::route('mail', $email)->notify($notification);

        return $invitation->load(['role', 'inviter']);
    }

    public function revoke(WorkspaceContext $ctx, Invitation $invitation): void
    {
        if (! $invitation->isPending()) {
            return; // already accepted, revoked or expired: nothing to do
        }
        $invitation->forceFill(['revoked_at' => now()])->save();
        $this->audit->record('invitation.revoked', $ctx->workspace, $invitation, ['email' => $invitation->email]);
    }

    public function findPending(string $token): Invitation
    {
        $invitation = Invitation::query()->where('token_hash', Invitation::hashToken($token))
            ->with(['workspace', 'role', 'inviter'])->first();

        if (! $invitation || ! $invitation->isPending()) {
            // Expired, revoked, used and unknown tokens look the same.
            throw new ApiException('invitation.not_found', 'This invitation link is invalid or has expired.', 404);
        }

        return $invitation;
    }

    public function accept(User $user, string $token): Workspace
    {
        $invitation = $this->findPending($token);

        if (Str::lower($user->email) !== $invitation->email) {
            throw new ApiException(
                'invitation.email_mismatch',
                'This invitation was sent to a different email address. Sign in with that address to accept it.',
                403,
            );
        }

        $workspace = DB::transaction(function () use ($user, $invitation): Workspace {
            $locked = Invitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw new ApiException('invitation.not_found', 'This invitation link is invalid or has expired.', 404);
            }

            $membership = WorkspaceMembership::query()->firstOrNew([
                'workspace_id' => $invitation->workspace_id,
                'user_id' => $user->id,
            ]);
            $membership->fill(['status' => MembershipStatus::Active, 'joined_at' => $membership->joined_at ?? now()])->save();
            $membership->roles()->syncWithoutDetaching([$invitation->role_id]);

            $locked->forceFill(['accepted_at' => now(), 'accepted_by' => $user->id])->save();
            $this->audit->record('invitation.accepted', $invitation->workspace, $membership, [
                'invitation_id' => $invitation->id,
                'role' => $invitation->role->key,
            ], $user);

            return $invitation->workspace;
        });

        $invitation->inviter?->notify(new InvitationAcceptedNotification($workspace->id, $workspace->name, $user->name));

        return $workspace;
    }
}
