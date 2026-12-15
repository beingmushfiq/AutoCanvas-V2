<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Ugc\Domain\UgcCampaign;
use App\Modules\Ugc\Domain\UgcCreator;
use App\Modules\Ugc\Domain\UgcDeliverable;
use App\Modules\Ugc\Domain\UgcParticipant;
use App\Modules\Ugc\Domain\UgcRelease;
use App\Modules\Ugc\Domain\UgcReviewComment;
use App\Modules\Ugc\Domain\UgcRevision;
use App\Modules\Ugc\Notifications\UgcNotification;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Submissions, review and approval (UGC_CREATION.md §3, §4, §8). Every revision keeps its source
 * file, submitter and time. Approval needs an active licence; synthetic content needs documented
 * likeness and voice consent; testimonials need substantiation; paid work needs a disclosure.
 */
final class DeliverableService
{
    public function __construct(
        private readonly UgcAccess $access,
        private readonly UgcRights $rights,
        private readonly CampaignService $campaigns,
        private readonly AuditLog $audit,
    ) {}

    /** @param array{title: string, media_asset_id: string, content_class: string, disclosure?: string|null, is_testimonial?: bool, substantiation?: string|null, note?: string|null} $data */
    public function submit(WorkspaceContext $ctx, UgcCampaign $campaign, array $data): UgcDeliverable
    {
        $participant = $this->access->participation($ctx, $campaign, mustHaveAccepted: true);
        if ($campaign->status !== 'open') {
            throw new ApiException('ugc.not_open', 'This campaign isn\'t taking submissions.', 409);
        }
        $this->validateClassification($campaign, $participant, $data);
        $asset = $this->ownUpload($ctx, $data['media_asset_id']);

        return DB::transaction(function () use ($ctx, $campaign, $participant, $data, $asset): UgcDeliverable {
            $deliverable = UgcDeliverable::query()->create([
                'workspace_id' => $ctx->workspace->id, 'campaign_id' => $campaign->id, 'creator_id' => $participant->creator_id,
                'title' => $data['title'], 'content_class' => $data['content_class'], 'disclosure' => self::clean($data['disclosure'] ?? null),
                'is_testimonial' => (bool) ($data['is_testimonial'] ?? false), 'substantiation' => self::clean($data['substantiation'] ?? null),
            ]);
            $this->addRevision($ctx, $deliverable, $asset, $data['note'] ?? null);
            $this->audit->record('ugc.deliverable_submitted', $ctx->workspace, $deliverable, ['title' => $data['title'], 'class' => $data['content_class']], $ctx->user);
            $this->campaigns->notifyManagers($ctx->workspace, $campaign, 'ugc.submission', "{$participant->creator->name} submitted \"{$data['title']}\" for \"{$campaign->name}\".");

            return $deliverable;
        });
    }

    public function revise(WorkspaceContext $ctx, UgcDeliverable $deliverable, string $assetId, ?string $note): UgcDeliverable
    {
        $this->access->ensureCanSee($ctx, $deliverable);
        $creator = $this->access->creatorFor($ctx);
        if ($creator === null || $creator->id !== $deliverable->creator_id) {
            throw new ApiException('not_found', 'Not found.', 404);
        }
        if ($deliverable->status !== 'changes_requested') {
            throw new ApiException('ugc.not_awaiting_revision', 'Changes haven\'t been requested on this submission.', 409);
        }
        $asset = $this->ownUpload($ctx, $assetId);
        DB::transaction(function () use ($ctx, $deliverable, $asset, $note): void {
            $this->addRevision($ctx, $deliverable, $asset, $note);
            $deliverable->forceFill(['status' => 'submitted'])->save();
        });
        $this->audit->record('ugc.deliverable_revised', $ctx->workspace, $deliverable, ['revision' => $deliverable->currentRevision?->number], $ctx->user);
        $this->campaigns->notifyManagers($ctx->workspace, $deliverable->campaign, 'ugc.submission', "{$creator->name} sent a new version of \"{$deliverable->title}\".");

        return $deliverable;
    }

    public function comment(WorkspaceContext $ctx, UgcDeliverable $deliverable, string $body, ?int $atSeconds): UgcReviewComment
    {
        $this->access->ensureCanSee($ctx, $deliverable);
        $comment = UgcReviewComment::query()->create([
            'workspace_id' => $ctx->workspace->id, 'deliverable_id' => $deliverable->id, 'revision_id' => $deliverable->current_revision_id,
            'author_id' => $ctx->user->id, 'body' => $body, 'at_seconds' => $atSeconds, 'created_at' => now(),
        ]);
        if ($this->access->manages($ctx)) {
            $this->notifyCreator($ctx, $deliverable, "New comment on \"{$deliverable->title}\".");
        }

        return $comment;
    }

    public function requestChanges(WorkspaceContext $ctx, UgcDeliverable $deliverable, string $message): UgcDeliverable
    {
        $this->ensureStatus($deliverable, 'submitted');
        DB::transaction(function () use ($ctx, $deliverable, $message): void {
            $this->comment($ctx, $deliverable, $message, null);
            $deliverable->forceFill(['status' => 'changes_requested'])->save();
        });
        $this->audit->record('ugc.changes_requested', $ctx->workspace, $deliverable, [], $ctx->user);
        $this->notifyCreator($ctx, $deliverable, "Changes were requested on \"{$deliverable->title}\".");

        return $deliverable;
    }

    public function approve(WorkspaceContext $ctx, UgcDeliverable $deliverable): UgcDeliverable
    {
        $this->ensureStatus($deliverable, 'submitted');
        $problems = $this->approvalProblems($deliverable);
        if ($problems !== []) {
            throw new ApiException('ugc.cannot_approve', $problems[0], 422, ['problems' => $problems]);
        }
        $deliverable->forceFill(['status' => 'approved', 'decided_by' => $ctx->user->id, 'decided_at' => now()])->save();
        $this->audit->record('ugc.deliverable_approved', $ctx->workspace, $deliverable, ['revision' => $deliverable->currentRevision?->number], $ctx->user);
        $this->notifyCreator($ctx, $deliverable, "\"{$deliverable->title}\" was approved.");

        return $deliverable;
    }

    public function reject(WorkspaceContext $ctx, UgcDeliverable $deliverable, string $reason): UgcDeliverable
    {
        $this->ensureStatus($deliverable, 'submitted');
        DB::transaction(function () use ($ctx, $deliverable, $reason): void {
            $this->comment($ctx, $deliverable, $reason, null);
            $deliverable->forceFill(['status' => 'rejected', 'decided_by' => $ctx->user->id, 'decided_at' => now()])->save();
        });
        $this->audit->record('ugc.deliverable_rejected', $ctx->workspace, $deliverable, [], $ctx->user);
        $this->notifyCreator($ctx, $deliverable, "\"{$deliverable->title}\" was declined.");

        return $deliverable;
    }

    /**
     * Puts an approved image into the brand's content library, carrying its licence link,
     * classification and disclosure so publishing can enforce them.
     */
    public function addToLibrary(WorkspaceContext $ctx, UgcDeliverable $deliverable): MediaAsset
    {
        $this->ensureStatus($deliverable, 'approved');
        if ($deliverable->library_asset_id !== null) {
            throw new ApiException('ugc.already_in_library', 'This content is already in the library.', 409);
        }
        $asset = $deliverable->currentRevision->asset ?? throw new ApiException('ugc.no_file', 'This submission has no file.', 409);
        if (! str_starts_with((string) $asset->mime_type, 'image/')) {
            throw new ApiException('ugc.not_an_image', 'Only images can be added to the content library for now. Download videos from here.', 422);
        }
        DB::transaction(function () use ($deliverable, $asset): void {
            $asset->forceFill([
                'origin' => 'library', 'brand_id' => $deliverable->campaign->brand_id, 'rights_status' => 'licensed',
                'ugc_deliverable_id' => $deliverable->id, 'content_class' => $deliverable->content_class, 'disclosure' => $deliverable->disclosure,
            ])->save();
            $deliverable->forceFill(['library_asset_id' => $asset->id])->save();
        });
        $this->audit->record('ugc.added_to_library', $ctx->workspace, $deliverable, ['asset' => $asset->id], $ctx->user);

        return $asset;
    }

    /** @return list<string> Why this submission can't be approved yet. */
    public function approvalProblems(UgcDeliverable $deliverable): array
    {
        $problems = [];
        $asset = $deliverable->currentRevision?->asset;
        if ($asset === null || $asset->status !== MediaAsset::READY) {
            $problems[] = 'The latest file is still being checked, or was rejected.';
        }
        $grant = $this->rights->activeGrant($deliverable->campaign_id, $deliverable->creator_id);
        if ($grant === null || ! UgcRights::isCurrent($grant, now())) {
            $problems[] = 'There is no current licence from this creator. Propose terms for them to accept, or record a signed agreement.';
        }
        if ($deliverable->content_class === 'synthetic' && ! UgcRelease::query()->where('campaign_id', $deliverable->campaign_id)->where('creator_id', $deliverable->creator_id)->where('kind', 'likeness_voice')->exists()) {
            $problems[] = 'Synthetic content needs a recorded likeness and voice consent.';
        }
        if ($deliverable->is_testimonial && trim((string) $deliverable->substantiation) === '') {
            $problems[] = 'A testimonial needs substantiation of the experience it describes.';
        }

        return $problems;
    }

    /** @param array{content_class: string, disclosure?: string|null, is_testimonial?: bool, substantiation?: string|null} $data */
    private function validateClassification(UgcCampaign $campaign, UgcParticipant $participant, array $data): void
    {
        $errors = [];
        if (! array_key_exists($data['content_class'], (array) config('ugc.content_classes'))) {
            $errors['content_class'][] = 'Say how this content was made.';
        }
        $disclosure = self::clean($data['disclosure'] ?? null);
        if ($disclosure === null && (($participant->fee ?? 0) > 0 || in_array($data['content_class'], ['synthetic', 'ai_assisted'], true))) {
            $errors['disclosure'][] = in_array($data['content_class'], ['synthetic', 'ai_assisted'], true)
                ? 'AI-made or AI-edited content needs a disclosure, such as "Made with AI".'
                : 'Paid work needs a disclosure, such as "#ad" or "Paid partnership".';
        }
        if (($data['is_testimonial'] ?? false) && self::clean($data['substantiation'] ?? null) === null) {
            $errors['substantiation'][] = 'Describe the real experience this testimonial is based on.';
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'The submission has problems to fix.', 422, ['fields' => $errors]);
        }
    }

    private function ownUpload(WorkspaceContext $ctx, string $assetId): MediaAsset
    {
        return MediaAsset::query()->where('workspace_id', $ctx->workspace->id)->where('origin', 'ugc')->where('uploaded_by', $ctx->user->id)
            ->whereIn('status', [MediaAsset::PROCESSING, MediaAsset::READY])->whereKey($assetId)->first()
            ?? throw new ApiException('validation_failed', 'Upload the file first.', 422, ['fields' => ['media_asset_id' => ['Upload the file first.']]]);
    }

    private function addRevision(WorkspaceContext $ctx, UgcDeliverable $deliverable, MediaAsset $asset, ?string $note): void
    {
        $number = (int) UgcRevision::query()->where('deliverable_id', $deliverable->id)->max('number') + 1;
        $revision = UgcRevision::query()->create([
            'workspace_id' => $ctx->workspace->id, 'deliverable_id' => $deliverable->id, 'number' => $number, 'media_asset_id' => $asset->id,
            'note' => self::clean($note), 'submitted_by' => $ctx->user->id, 'submitted_at' => now(),
        ]);
        $asset->forceFill(['ugc_deliverable_id' => $deliverable->id])->save();
        $deliverable->forceFill(['current_revision_id' => $revision->id])->save();
        $deliverable->unsetRelation('currentRevision');
    }

    private function ensureStatus(UgcDeliverable $deliverable, string $status): void
    {
        if ($deliverable->status !== $status) {
            throw new ApiException('ugc.wrong_status', 'This submission isn\'t waiting for that step.', 409);
        }
    }

    private function notifyCreator(WorkspaceContext $ctx, UgcDeliverable $deliverable, string $message): void
    {
        $creator = UgcCreator::query()->find($deliverable->creator_id);
        if ($creator?->user_id !== null && $creator->user_id !== $ctx->user->id) {
            User::query()->find($creator->user_id)?->notify(new UgcNotification('ugc.update', $ctx->workspace->id, $deliverable->campaign_id, $deliverable->campaign->name, $message));
        }
    }

    private static function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
