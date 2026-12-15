<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Application;

use App\Modules\Media\Application\MediaStorage;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Ugc\Domain\UgcCampaign;
use App\Modules\Ugc\Domain\UgcCreator;
use App\Modules\Ugc\Domain\UgcDeliverable;
use App\Modules\Ugc\Domain\UgcParticipant;
use App\Modules\Ugc\Domain\UgcPaymentMilestone;
use App\Modules\Ugc\Domain\UgcRelease;
use App\Modules\Ugc\Domain\UgcReviewComment;
use App\Modules\Ugc\Domain\UgcRevision;
use App\Modules\Ugc\Domain\UgcRightsGrant;

/** API shapes. Creators never see budgets, other creators, or the brand's proof files. */
final class UgcPresenter
{
    public function __construct(private readonly MediaStorage $storage, private readonly DeliverableService $deliverables) {}

    /** @return array<string, mixed> */
    public function creator(UgcCreator $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'handle' => $c->handle, 'country' => $c->country,
            'languages' => $c->languages, 'niches' => $c->niches, 'portfolio_url' => $c->portfolio_url, 'rate_note' => $c->rate_note,
            'notes' => $c->notes, 'status' => $c->status, 'joined' => $c->user_id !== null, 'created_at' => $c->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function campaign(UgcCampaign $c, bool $manager): array
    {
        $c->loadMissing('brand');
        $data = [
            'id' => $c->id, 'brand' => ['id' => $c->brand->id, 'name' => $c->brand->name], 'name' => $c->name, 'status' => $c->status,
            'objective' => $c->objective, 'audience' => $c->audience, 'product' => $c->product, 'key_messages' => $c->key_messages,
            'platforms' => $c->platforms, 'deliverables' => $c->deliverables, 'creator_brief' => $c->creator_brief,
            'deadline' => $c->deadline?->toDateString(), 'rights' => (object) $c->rights, 'currency' => $c->currency,
            'opened_at' => $c->opened_at?->toIso8601String(), 'created_at' => $c->created_at->toIso8601String(),
        ];
        if ($manager) {
            $data['budget'] = $c->budget;
            $data['missing'] = CampaignService::missing($c);
            $data['counts'] = [
                'creators' => UgcParticipant::query()->where('campaign_id', $c->id)->whereIn('status', ['invited', 'accepted'])->count(),
                'awaiting_review' => UgcDeliverable::query()->where('campaign_id', $c->id)->where('status', 'submitted')->count(),
                'approved' => UgcDeliverable::query()->where('campaign_id', $c->id)->where('status', 'approved')->count(),
            ];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function participant(UgcParticipant $p, bool $manager): array
    {
        $p->loadMissing('creator');
        $grants = UgcRightsGrant::query()->where('campaign_id', $p->campaign_id)->where('creator_id', $p->creator_id)->whereIn('status', ['proposed', 'active'])->orderByDesc('created_at')->get();

        return [
            'id' => $p->id, 'status' => $p->status, 'fee' => $p->fee, 'responded_at' => $p->responded_at?->toIso8601String(),
            'creator' => $manager ? ['id' => $p->creator->id, 'name' => $p->creator->name, 'email' => $p->creator->email, 'handle' => $p->creator->handle, 'joined' => $p->creator->user_id !== null]
                : ['id' => $p->creator->id, 'name' => $p->creator->name, 'handle' => $p->creator->handle],
            'licences' => $grants->map(fn (UgcRightsGrant $g): array => $this->grant($g, $manager))->values()->all(),
            'releases' => $manager ? UgcRelease::query()->where('campaign_id', $p->campaign_id)->where('creator_id', $p->creator_id)->orderBy('created_at')->get()->map(fn (UgcRelease $r): array => $this->release($r))->all() : [],
            'milestones' => UgcPaymentMilestone::query()->where('campaign_id', $p->campaign_id)->where('creator_id', $p->creator_id)->orderBy('created_at')->get()->map(fn (UgcPaymentMilestone $m): array => $this->milestone($m, $manager))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function grant(UgcRightsGrant $g, bool $manager): array
    {
        return [
            'id' => $g->id, 'status' => $g->status, 'current' => UgcRights::isCurrent($g, now()),
            ...RightsService::terms($g),
            'accepted_at' => $g->accepted_at?->toIso8601String(), 'acceptance_method' => $g->acceptance_evidence['method'] ?? null,
            'evidence' => $manager ? $this->file($g->evidence_asset_id) : null,
        ];
    }

    /** @return array<string, mixed> */
    public function release(UgcRelease $r): array
    {
        return ['id' => $r->id, 'creator_id' => $r->creator_id, 'kind' => $r->kind, 'subject' => $r->subject, 'note' => $r->note, 'evidence' => $this->file($r->evidence_asset_id), 'created_at' => $r->created_at->toIso8601String()];
    }

    /** @return array<string, mixed> */
    public function milestone(UgcPaymentMilestone $m, bool $manager): array
    {
        return [
            'id' => $m->id, 'creator_id' => $m->creator_id, 'label' => $m->label, 'amount' => $m->amount, 'currency' => $m->currency,
            'due_on' => $m->due_on?->toDateString(), 'status' => $m->status, 'paid_on' => $m->paid_on?->toDateString(),
            'payment_reference' => $manager ? $m->payment_reference : null, 'evidence' => $manager ? $this->file($m->evidence_asset_id) : null,
        ];
    }

    /** @return array<string, mixed> */
    public function deliverable(UgcDeliverable $d, bool $manager, bool $detail = false): array
    {
        $d->loadMissing(['creator', 'currentRevision.asset']);
        $data = [
            'id' => $d->id, 'campaign_id' => $d->campaign_id, 'creator' => ['id' => $d->creator->id, 'name' => $d->creator->name],
            'title' => $d->title, 'status' => $d->status, 'content_class' => $d->content_class, 'disclosure' => $d->disclosure,
            'is_testimonial' => $d->is_testimonial, 'substantiation' => $d->substantiation, 'in_library' => $d->library_asset_id !== null,
            'current_revision' => $d->currentRevision ? $this->revision($d->currentRevision) : null,
            'created_at' => $d->created_at->toIso8601String(), 'updated_at' => $d->updated_at->toIso8601String(),
        ];
        if ($detail) {
            $data['revisions'] = $d->revisions()->with('asset')->get()->map(fn (UgcRevision $r): array => $this->revision($r))->all();
            $data['comments'] = UgcReviewComment::query()->with('author')->where('deliverable_id', $d->id)->orderBy('created_at')->get()->map(fn (UgcReviewComment $c): array => [
                'id' => $c->id, 'revision_id' => $c->revision_id, 'author' => $c->author?->name, 'body' => $c->body, 'at_seconds' => $c->at_seconds, 'created_at' => $c->created_at->toIso8601String(),
            ])->all();
            $data['approval_problems'] = $manager && $d->status === 'submitted' ? $this->deliverables->approvalProblems($d) : [];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function revision(UgcRevision $r): array
    {
        return ['id' => $r->id, 'number' => $r->number, 'note' => $r->note, 'submitted_at' => $r->submitted_at->toIso8601String(), 'file' => $this->fileOf($r->asset)];
    }

    /** @return array<string, mixed>|null */
    public function file(?string $assetId): ?array
    {
        return $assetId === null ? null : $this->fileOf(MediaAsset::query()->with('renditions')->find($assetId));
    }

    /** @return array<string, mixed>|null */
    public function fileOf(?MediaAsset $a): ?array
    {
        if ($a === null) {
            return null;
        }
        $ready = $a->status === MediaAsset::READY;
        $expires = now()->addMinutes((int) config('media.download_url_ttl_minutes'));
        $thumb = $ready ? $a->thumbnail() : null;

        return [
            'id' => $a->id, 'filename' => $a->filename, 'status' => $a->status, 'mime_type' => $a->mime_type, 'size_bytes' => $a->size_bytes, 'failure_reason' => $a->failure_reason,
            'url' => $ready ? $this->storage->temporaryUrl($a->storage_key, $expires) : null,
            'thumbnail_url' => $thumb ? $this->storage->temporaryUrl($thumb->storage_key, $expires) : null,
        ];
    }
}
