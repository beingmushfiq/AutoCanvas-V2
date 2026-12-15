<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Application;

use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Ugc\Domain\UgcCampaign;
use App\Modules\Ugc\Domain\UgcCreator;
use App\Modules\Ugc\Domain\UgcDeliverable;
use App\Modules\Ugc\Domain\UgcParticipant;
use App\Shared\Http\Errors\ApiException;

/**
 * Who may see what: people with ugc.manage see every campaign; an invited creator sees only the
 * campaigns they're part of, and only their own submissions in them.
 */
final class UgcAccess
{
    public function manages(WorkspaceContext $ctx): bool
    {
        return $ctx->can('ugc.manage');
    }

    /** The creator record for the signed-in person, linked on first use by verified email. */
    public function creatorFor(WorkspaceContext $ctx): ?UgcCreator
    {
        $creator = UgcCreator::query()->where('workspace_id', $ctx->workspace->id)->where('user_id', $ctx->user->id)->first();
        if ($creator !== null || $ctx->user->email_verified_at === null) {
            return $creator;
        }
        $creator = UgcCreator::query()->where('workspace_id', $ctx->workspace->id)->whereNull('user_id')->where('email', strtolower($ctx->user->email))->first();
        $creator?->forceFill(['user_id' => $ctx->user->id])->save();

        return $creator;
    }

    /** The caller's participation in a campaign; 404 when they aren't part of it. */
    public function participation(WorkspaceContext $ctx, UgcCampaign $campaign, bool $mustHaveAccepted = false): UgcParticipant
    {
        $creator = $this->creatorFor($ctx);
        $participant = $creator === null ? null : UgcParticipant::query()->where('campaign_id', $campaign->id)->where('creator_id', $creator->id)
            ->whereIn('status', $mustHaveAccepted ? ['accepted'] : ['invited', 'accepted'])->first();
        if ($participant === null) {
            throw new ApiException($mustHaveAccepted ? 'ugc.not_participating' : 'not_found', $mustHaveAccepted ? 'Accept the invitation to this campaign first.' : 'Not found.', $mustHaveAccepted ? 409 : 404);
        }

        return $participant;
    }

    /** Managers see any deliverable; a creator only their own. */
    public function ensureCanSee(WorkspaceContext $ctx, UgcDeliverable $deliverable): void
    {
        if ($this->manages($ctx)) {
            return;
        }
        $creator = $this->creatorFor($ctx);
        if ($creator === null || $creator->id !== $deliverable->creator_id) {
            throw new ApiException('not_found', 'Not found.', 404);
        }
    }
}
