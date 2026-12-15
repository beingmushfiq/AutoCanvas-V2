<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Ugc\Domain\UgcCampaign;
use App\Modules\Ugc\Domain\UgcCreator;
use App\Modules\Ugc\Domain\UgcRelease;
use App\Modules\Ugc\Domain\UgcRightsGrant;
use App\Modules\Ugc\Notifications\UgcNotification;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Licences and releases as first-class records (UGC_CREATION.md §6). A licence is proposed by the
 * brand and becomes active when the creator accepts it in AutoCanvas (recorded with a hash of the
 * exact terms) or when the brand records an agreement signed elsewhere, with the signed file.
 */
final class RightsService
{
    public function __construct(
        private readonly CampaignService $campaigns,
        private readonly UgcAccess $access,
        private readonly AuditLog $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function propose(WorkspaceContext $ctx, UgcCampaign $campaign, array $data): UgcRightsGrant
    {
        $this->campaigns->requireParticipant($campaign, (string) $data['creator_id']);
        $channels = array_values(array_unique((array) $data['channels']));
        $territories = array_values(array_unique(array_map(fn ($t): string => $t === 'worldwide' ? 'worldwide' : strtoupper((string) $t), (array) $data['territories'])));
        $errors = [];
        foreach ($channels as $channel) {
            if (! is_string($channel) || ! array_key_exists($channel, (array) config('ugc.channels'))) {
                $errors['channels'][] = 'Choose channels from the list.';
                break;
            }
        }
        foreach ($territories as $territory) {
            if ($territory !== 'worldwide' && preg_match('/^[A-Z]{2}$/', $territory) !== 1) {
                $errors['territories'][] = 'Use "worldwide" or two-letter country codes.';
                break;
            }
        }
        if ($channels === []) {
            $errors['channels'][] = 'Choose at least one channel.';
        }
        if ($territories === []) {
            $errors['territories'][] = 'Choose at least one territory.';
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'The licence has problems to fix.', 422, ['fields' => $errors]);
        }
        $signedOutside = (bool) ($data['signed_outside'] ?? false);
        $evidence = $this->campaigns->evidenceAsset($ctx->workspace, isset($data['evidence_asset_id']) ? (string) $data['evidence_asset_id'] : null);
        if ($signedOutside && $evidence === null) {
            throw new ApiException('validation_failed', 'Attach the signed agreement.', 422, ['fields' => ['evidence_asset_id' => ['Attach the signed agreement.']]]);
        }

        $evidenceId = $evidence?->id;

        return DB::transaction(function () use ($ctx, $campaign, $data, $channels, $territories, $signedOutside, $evidence, $evidenceId): UgcRightsGrant {
            // A new proposal replaces any earlier one still waiting.
            UgcRightsGrant::query()->where('campaign_id', $campaign->id)->where('creator_id', $data['creator_id'])->where('status', 'proposed')
                ->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_reason' => 'Replaced by a new proposal']);
            $grant = UgcRightsGrant::query()->create([
                'workspace_id' => $ctx->workspace->id, 'campaign_id' => $campaign->id, 'creator_id' => $data['creator_id'],
                'channels' => $channels, 'territories' => $territories, 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
                'paid_usage' => (bool) ($data['paid_usage'] ?? false), 'whitelisting' => (bool) ($data['whitelisting'] ?? false),
                'exclusive_until' => $data['exclusive_until'] ?? null, 'edits_allowed' => (bool) ($data['edits_allowed'] ?? false),
                'sublicensing' => (bool) ($data['sublicensing'] ?? false), 'evidence_asset_id' => $evidence?->id, 'recorded_by' => $ctx->user->id,
                'status' => $signedOutside ? 'active' : 'proposed',
                'accepted_at' => $signedOutside ? now() : null,
                'acceptance_evidence' => $signedOutside ? ['method' => 'signed_document', 'asset_id' => (string) $evidenceId] : null,
            ]);
            if ($signedOutside) {
                $this->revokeOtherActive($grant);
            }
            $this->audit->record($signedOutside ? 'ugc.rights_recorded' : 'ugc.rights_proposed', $ctx->workspace, $grant, ['channels' => $channels, 'territories' => $territories, 'ends_on' => $data['ends_on']], $ctx->user);
            $creator = UgcCreator::query()->findOrFail((string) $data['creator_id']);
            if (! $signedOutside && $creator->user_id !== null) {
                User::query()->find($creator->user_id)?->notify(new UgcNotification('ugc.update', $ctx->workspace->id, $campaign->id, $campaign->name, "Please review and accept the licence terms for \"{$campaign->name}\"."));
            }

            return $grant;
        });
    }

    /** The creator agrees to the exact terms shown; a hash of them is kept as evidence. */
    public function accept(WorkspaceContext $ctx, UgcRightsGrant $grant, Request $request): UgcRightsGrant
    {
        $creator = $this->access->creatorFor($ctx);
        if ($creator === null || $creator->id !== $grant->creator_id) {
            throw new ApiException('not_found', 'Not found.', 404);
        }
        if ($grant->status !== 'proposed') {
            throw new ApiException('ugc.grant_not_open', 'These terms are no longer open for acceptance.', 409);
        }
        $salt = (string) config('app.key');
        DB::transaction(function () use ($ctx, $grant, $request, $salt): void {
            $grant->forceFill([
                'status' => 'active', 'accepted_at' => now(), 'accepted_by' => $ctx->user->id,
                'acceptance_evidence' => [
                    'method' => 'accepted_in_app', 'terms_sha256' => hash('sha256', (string) json_encode(self::terms($grant))),
                    'ip_hash' => hash_hmac('sha256', (string) $request->ip(), $salt), 'user_agent_hash' => hash_hmac('sha256', (string) $request->userAgent(), $salt),
                ],
            ])->save();
            $this->revokeOtherActive($grant);
        });
        $this->audit->record('ugc.rights_accepted', $ctx->workspace, $grant, ['terms' => self::terms($grant)], $ctx->user);
        $campaign = UgcCampaign::query()->findOrFail($grant->campaign_id);
        $this->campaigns->notifyManagers($ctx->workspace, $campaign, 'ugc.submission', "{$creator->name} accepted the licence for \"{$campaign->name}\".");

        return $grant;
    }

    public function revoke(WorkspaceContext $ctx, UgcRightsGrant $grant, string $reason): UgcRightsGrant
    {
        if ($grant->status === 'revoked') {
            return $grant;
        }
        $grant->forceFill(['status' => 'revoked', 'revoked_at' => now(), 'revoked_reason' => $reason])->save();
        $this->audit->record('ugc.rights_revoked', $ctx->workspace, $grant, ['reason' => $reason], $ctx->user);

        return $grant;
    }

    /** @param array{creator_id: string, kind: string, subject: string, evidence_asset_id?: string|null, note?: string|null} $data */
    public function addRelease(WorkspaceContext $ctx, UgcCampaign $campaign, array $data): UgcRelease
    {
        $this->campaigns->requireParticipant($campaign, $data['creator_id']);
        if (! array_key_exists($data['kind'], (array) config('ugc.release_kinds'))) {
            throw new ApiException('validation_failed', 'Choose a release type from the list.', 422, ['fields' => ['kind' => ['Choose a release type.']]]);
        }
        $evidence = $this->campaigns->evidenceAsset($ctx->workspace, $data['evidence_asset_id'] ?? null);
        $release = UgcRelease::query()->create([
            'workspace_id' => $ctx->workspace->id, 'campaign_id' => $campaign->id, 'creator_id' => $data['creator_id'], 'kind' => $data['kind'],
            'subject' => $data['subject'], 'evidence_asset_id' => $evidence?->id, 'note' => $data['note'] ?? null, 'recorded_by' => $ctx->user->id,
        ]);
        $this->audit->record('ugc.release_recorded', $ctx->workspace, $release, ['kind' => $data['kind'], 'subject' => $data['subject']], $ctx->user);

        return $release;
    }

    /** Daily: warn the brand team before licences end. */
    public function warnExpiring(): int
    {
        $days = (int) config('ugc.expiry_warning_days');
        $grants = UgcRightsGrant::query()->where('status', 'active')->whereNull('expiry_notified_at')
            ->whereBetween('ends_on', [now()->toDateString(), now()->addDays($days)->toDateString()])->get();
        foreach ($grants as $grant) {
            $campaign = UgcCampaign::query()->find($grant->campaign_id);
            $workspace = Workspace::query()->find($grant->workspace_id);
            $creator = UgcCreator::query()->find($grant->creator_id);
            if ($campaign && $workspace && $creator) {
                $this->campaigns->notifyManagers($workspace, $campaign, 'ugc.rights_expiring', "The licence for {$creator->name}'s content in \"{$campaign->name}\" ends on {$grant->ends_on->toFormattedDateString()}. After that the content can't be used until it's renewed.");
            }
            $grant->forceFill(['expiry_notified_at' => now()])->save();
        }

        return $grants->count();
    }

    /** @return array<string, mixed> */
    public static function terms(UgcRightsGrant $g): array
    {
        return [
            'channels' => $g->channels, 'territories' => $g->territories, 'starts_on' => $g->starts_on->toDateString(), 'ends_on' => $g->ends_on->toDateString(),
            'paid_usage' => $g->paid_usage, 'whitelisting' => $g->whitelisting, 'exclusive_until' => $g->exclusive_until?->toDateString(),
            'edits_allowed' => $g->edits_allowed, 'sublicensing' => $g->sublicensing,
        ];
    }

    private function revokeOtherActive(UgcRightsGrant $grant): void
    {
        UgcRightsGrant::query()->where('campaign_id', $grant->campaign_id)->where('creator_id', $grant->creator_id)->where('status', 'active')->whereKeyNot($grant->id)
            ->update(['status' => 'revoked', 'revoked_at' => now(), 'revoked_reason' => 'Replaced by a newer licence']);
    }
}
