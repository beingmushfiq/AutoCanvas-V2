<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Tenancy\Application\InvitationService;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Invitation;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\Ugc\Domain\UgcCampaign;
use App\Modules\Ugc\Domain\UgcCreator;
use App\Modules\Ugc\Domain\UgcParticipant;
use App\Modules\Ugc\Domain\UgcPaymentMilestone;
use App\Modules\Ugc\Notifications\UgcNotification;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;

/** Invited creators, campaign briefs, invitations and externally paid milestones (UGC_CREATION.md §2–§5). */
final class CampaignService
{
    public function __construct(
        private readonly InvitationService $invitations,
        private readonly UgcAccess $access,
        private readonly AuditLog $audit,
    ) {}

    // --- Creators ---

    /** @param array<string, mixed> $data */
    public function saveCreator(WorkspaceContext $ctx, ?UgcCreator $creator, array $data): UgcCreator
    {
        $email = isset($data['email']) ? strtolower(trim((string) $data['email'])) : $creator?->email;
        $taken = UgcCreator::query()->where('workspace_id', $ctx->workspace->id)->where('email', $email)
            ->when($creator !== null, fn ($q) => $q->whereKeyNot($creator?->id))->exists();
        if ($taken) {
            throw new ApiException('ugc.creator_exists', 'A creator with this email is already in the directory.', 409, ['fields' => ['email' => ['Already in the directory.']]]);
        }
        $creator ??= new UgcCreator(['workspace_id' => $ctx->workspace->id, 'created_by' => $ctx->user->id, 'languages' => [], 'niches' => []]);
        $creator->fill(array_intersect_key($data, array_flip(['name', 'handle', 'country', 'languages', 'niches', 'portfolio_url', 'rate_note', 'notes', 'status'])));
        $creator->email = (string) $email;
        if ($creator->country !== null) {
            $creator->country = strtoupper($creator->country);
        }
        $new = ! $creator->exists;
        $creator->save();
        $this->audit->record($new ? 'ugc.creator_added' : 'ugc.creator_updated', $ctx->workspace, $creator, ['fields' => array_keys($data)], $ctx->user);

        return $creator;
    }

    // --- Campaigns ---

    /** @param array<string, mixed> $data */
    public function saveCampaign(WorkspaceContext $ctx, ?UgcCampaign $campaign, array $data): UgcCampaign
    {
        if (isset($data['brand_id']) && ! Brand::query()->where('workspace_id', $ctx->workspace->id)->whereKey($data['brand_id'])->exists()) {
            throw new ApiException('validation_failed', 'Choose a brand from this workspace.', 422, ['fields' => ['brand_id' => ['Choose a brand from this workspace.']]]);
        }
        $campaign ??= new UgcCampaign([
            'workspace_id' => $ctx->workspace->id, 'created_by' => $ctx->user->id, 'key_messages' => [], 'platforms' => [], 'deliverables' => [],
            'rights' => [], 'currency' => $ctx->workspace->currency,
        ]);
        if ($campaign->status === 'closed') {
            throw new ApiException('ugc.campaign_closed', 'This campaign is closed.', 409);
        }
        $campaign->fill(array_intersect_key($data, array_flip(['brand_id', 'name', 'objective', 'audience', 'product', 'key_messages', 'platforms', 'deliverables', 'creator_brief', 'budget', 'currency', 'deadline', 'rights'])));
        if ($campaign->status === 'open' && ($missing = self::missing($campaign)) !== []) {
            throw new ApiException('ugc.brief_incomplete', 'An open campaign needs a complete brief.', 422, ['missing' => $missing]);
        }
        $new = ! $campaign->exists;
        $campaign->save();
        $this->audit->record($new ? 'ugc.campaign_created' : 'ugc.campaign_updated', $ctx->workspace, $campaign, ['fields' => array_keys($data)], $ctx->user);

        return $campaign;
    }

    /**
     * What's still needed before creators can see the campaign: brief, budget, deadline and the
     * rights the brand expects (UGC_CREATION.md §8).
     *
     * @return list<string>
     */
    public static function missing(UgcCampaign $c): array
    {
        $rights = $c->rights;
        $checks = [
            'objective' => trim((string) $c->objective) !== '',
            'audience' => trim((string) $c->audience) !== '',
            'product' => trim((string) $c->product) !== '',
            'deliverables' => $c->deliverables !== [],
            'budget' => $c->budget !== null && $c->budget > 0,
            'deadline' => $c->deadline !== null && $c->deadline->isFuture(),
            'rights.channels' => ($rights['channels'] ?? []) !== [],
            'rights.territories' => ($rights['territories'] ?? []) !== [],
            'rights.term_days' => (int) ($rights['term_days'] ?? 0) > 0,
        ];

        return array_keys(array_filter($checks, fn (bool $ok): bool => ! $ok));
    }

    public function open(WorkspaceContext $ctx, UgcCampaign $campaign): UgcCampaign
    {
        if ($campaign->status !== 'draft') {
            throw new ApiException('ugc.not_draft', 'Only a draft campaign can be opened.', 409);
        }
        if (($missing = self::missing($campaign)) !== []) {
            throw new ApiException('ugc.brief_incomplete', 'Complete the brief, budget, deadline and expected rights before inviting creators.', 422, ['missing' => $missing]);
        }
        $campaign->forceFill(['status' => 'open', 'opened_at' => now()])->save();
        $this->audit->record('ugc.campaign_opened', $ctx->workspace, $campaign, [], $ctx->user);

        return $campaign;
    }

    public function close(WorkspaceContext $ctx, UgcCampaign $campaign): UgcCampaign
    {
        $campaign->forceFill(['status' => 'closed'])->save();
        $this->audit->record('ugc.campaign_closed', $ctx->workspace, $campaign, [], $ctx->user);

        return $campaign;
    }

    // --- Participants ---

    /**
     * Invites a creator. Someone who isn't in the workspace yet gets a workspace invitation with
     * the Creator role, which shows them only the campaigns they're part of.
     */
    public function invite(WorkspaceContext $ctx, UgcCampaign $campaign, UgcCreator $creator, ?int $fee): UgcParticipant
    {
        if ($campaign->status !== 'open') {
            throw new ApiException('ugc.not_open', 'Open the campaign before inviting creators.', 409);
        }
        if ($creator->status !== 'active') {
            throw new ApiException('ugc.creator_archived', 'This creator is archived.', 409);
        }

        return DB::transaction(function () use ($ctx, $campaign, $creator, $fee): UgcParticipant {
            $participant = UgcParticipant::query()->firstOrNew(['campaign_id' => $campaign->id, 'creator_id' => $creator->id], ['workspace_id' => $ctx->workspace->id]);
            if ($participant->exists && in_array($participant->status, ['invited', 'accepted'], true)) {
                throw new ApiException('ugc.already_invited', 'This creator is already part of the campaign.', 409);
            }
            $participant->forceFill(['status' => 'invited', 'fee' => $fee, 'invited_by' => $ctx->user->id, 'responded_at' => null])->save();

            $member = $this->memberFor($ctx->workspace, $creator);
            if ($member === null && ! $this->hasPendingInvitation($ctx->workspace, $creator->email)) {
                $this->invitations->invite($ctx, $creator->email, 'creator');
            }
            if ($member !== null) {
                $creator->forceFill(['user_id' => $member->user_id])->save();
                $member->user->notify(new UgcNotification('ugc.update', $ctx->workspace->id, $campaign->id, $campaign->name, "You're invited to the UGC campaign \"{$campaign->name}\"."));
            }
            $this->audit->record('ugc.creator_invited', $ctx->workspace, $participant, ['creator' => $creator->name, 'fee' => $fee], $ctx->user);

            return $participant;
        });
    }

    public function respond(WorkspaceContext $ctx, UgcCampaign $campaign, bool $accept): UgcParticipant
    {
        $participant = $this->access->participation($ctx, $campaign);
        if ($participant->status !== 'invited') {
            throw new ApiException('ugc.already_answered', 'You have already answered this invitation.', 409);
        }
        $participant->forceFill(['status' => $accept ? 'accepted' : 'declined', 'responded_at' => now()])->save();
        $this->audit->record($accept ? 'ugc.invitation_accepted' : 'ugc.invitation_declined', $ctx->workspace, $participant, [], $ctx->user);
        $this->notifyManagers($ctx->workspace, $campaign, 'ugc.submission', ($participant->creator->name).($accept ? ' accepted' : ' declined')." the invitation to \"{$campaign->name}\".");

        return $participant;
    }

    /** @param array{fee?: int|null, status?: string} $data */
    public function updateParticipant(WorkspaceContext $ctx, UgcParticipant $participant, array $data): UgcParticipant
    {
        if (array_key_exists('fee', $data)) {
            $participant->fee = $data['fee'];
        }
        if (($data['status'] ?? null) === 'removed') {
            $participant->status = 'removed';
        }
        $participant->save();
        $this->audit->record('ugc.participant_updated', $ctx->workspace, $participant, $data, $ctx->user);

        return $participant;
    }

    // --- Payment milestones (paid outside AutoCanvas) ---

    /** @param array{creator_id: string, label: string, amount: int, due_on?: string|null} $data */
    public function addMilestone(WorkspaceContext $ctx, UgcCampaign $campaign, array $data): UgcPaymentMilestone
    {
        $this->requireParticipant($campaign, $data['creator_id']);
        $milestone = UgcPaymentMilestone::query()->create([
            'workspace_id' => $ctx->workspace->id, 'campaign_id' => $campaign->id, 'creator_id' => $data['creator_id'], 'label' => $data['label'],
            'amount' => $data['amount'], 'currency' => $campaign->currency, 'due_on' => $data['due_on'] ?? null, 'recorded_by' => $ctx->user->id,
        ]);
        $this->audit->record('ugc.milestone_added', $ctx->workspace, $milestone, ['amount' => $data['amount']], $ctx->user);

        return $milestone;
    }

    /**
     * Marks a milestone paid outside AutoCanvas. A payment reference or proof file is required:
     * nothing is marked settled on a say-so (UGC_CREATION.md §8).
     *
     * @param  array{status: string, paid_on?: string|null, payment_reference?: string|null, evidence_asset_id?: string|null}  $data
     */
    public function updateMilestone(WorkspaceContext $ctx, UgcPaymentMilestone $milestone, array $data): UgcPaymentMilestone
    {
        if ($milestone->status !== 'planned') {
            throw new ApiException('ugc.milestone_settled', 'This milestone is already settled.', 409);
        }
        if ($data['status'] === 'paid_external') {
            $evidence = $this->evidenceAsset($ctx->workspace, $data['evidence_asset_id'] ?? null);
            $reference = trim((string) ($data['payment_reference'] ?? ''));
            if ($evidence === null && $reference === '') {
                throw new ApiException('validation_failed', 'Add the payment reference or attach proof of payment.', 422, ['fields' => ['payment_reference' => ['Add the payment reference or attach proof.']]]);
            }
            $milestone->forceFill(['status' => 'paid_external', 'paid_on' => $data['paid_on'] ?? now()->toDateString(), 'payment_reference' => $reference ?: null, 'evidence_asset_id' => $evidence?->id, 'recorded_by' => $ctx->user->id])->save();
        } else {
            $milestone->forceFill(['status' => 'cancelled'])->save();
        }
        $this->audit->record('ugc.milestone_'.$milestone->status, $ctx->workspace, $milestone, ['reference' => $milestone->payment_reference], $ctx->user);

        return $milestone;
    }

    public function evidenceAsset(Workspace $workspace, ?string $id): ?MediaAsset
    {
        if ($id === null) {
            return null;
        }

        return MediaAsset::query()->where('workspace_id', $workspace->id)->where('origin', 'evidence')->where('status', MediaAsset::READY)->whereKey($id)->first()
            ?? throw new ApiException('validation_failed', 'Upload the proof file first.', 422, ['fields' => ['evidence_asset_id' => ['Upload the file first.']]]);
    }

    public function requireParticipant(UgcCampaign $campaign, string $creatorId): UgcParticipant
    {
        return UgcParticipant::query()->where('campaign_id', $campaign->id)->where('creator_id', $creatorId)->whereIn('status', ['invited', 'accepted'])->first()
            ?? throw new ApiException('validation_failed', 'This creator isn\'t part of the campaign.', 422, ['fields' => ['creator_id' => ['Invite the creator first.']]]);
    }

    public function notifyManagers(Workspace $workspace, UgcCampaign $campaign, string $type, string $message): void
    {
        WorkspaceMembership::query()->with('user')->where('workspace_id', $workspace->id)->where('status', MembershipStatus::Active)->get()
            ->filter(fn (WorkspaceMembership $m): bool => in_array('ugc.manage', $m->permissionKeys(), true))
            ->each(fn (WorkspaceMembership $m) => $m->user->notify(new UgcNotification($type, $workspace->id, $campaign->id, $campaign->name, $message)));
    }

    private function memberFor(Workspace $workspace, UgcCreator $creator): ?WorkspaceMembership
    {
        return WorkspaceMembership::query()->with('user')->where('workspace_id', $workspace->id)->where('status', MembershipStatus::Active)
            ->whereHas('user', fn ($q) => $q->where('email', $creator->email))->first();
    }

    private function hasPendingInvitation(Workspace $workspace, string $email): bool
    {
        return Invitation::query()->where('workspace_id', $workspace->id)->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
    }
}
