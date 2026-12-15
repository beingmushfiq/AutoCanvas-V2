<?php

declare(strict_types=1);

namespace App\Modules\Content\Http\Resources;

use App\Modules\Brands\Domain\BrandProfileVersion;
use App\Modules\Content\Application\ContentValidator;
use App\Modules\Content\Domain\ContentApproval;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentStatus;
use App\Modules\Content\Domain\ContentVersion;
use App\Modules\Media\Application\MediaStorage;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Publishing\Domain\PublishingDestination as D;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Full content view: current version with per-account validation, history, publishing and allowed actions. */
final class ContentItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ContentItem $item */
        $item = $this->resource;
        $item->load(['currentVersion.creator', 'versions.creator', 'destinations.account', 'destinations.version']);
        /** @var ContentVersion $version */
        $version = $item->currentVersion;
        $validation = app(ContentValidator::class)->validate($item, $version);
        $ctx = app(WorkspaceContext::class);

        $accounts = SocialAccount::query()->whereIn('id', $version->accountIds())->get()->keyBy('id');
        $media = MediaAsset::query()->withTrashed()->with('renditions')->whereIn('id', $version->body['media_asset_ids'])->get()->keyBy('id');
        $storage = app(MediaStorage::class);
        $inFlight = $item->destinations->whereIn('status', D::IN_FLIGHT)->isNotEmpty();
        $selfBlocked = $version->created_by === $ctx->user->id && ! $ctx->workspace->allow_self_approval;
        $hasErrors = ContentValidator::hasErrors($validation);

        $approvals = ContentApproval::query()->whereIn('content_version_id', $item->versions->pluck('id'))
            ->with(['version', 'requester', 'reviewer', 'assignee'])->orderByDesc('updated_at')->orderByDesc('id')->get();

        return [
            'id' => $item->id,
            'brand_id' => $item->brand_id,
            'title' => $item->title,
            'status' => $item->status,
            'current_version' => [
                'id' => $version->id,
                'version_number' => $version->version_number,
                'text' => $version->body['text'],
                'media' => array_map(function (string $id) use ($media, $storage): array {
                    $asset = $media->get($id);
                    $thumb = $asset?->thumbnail();

                    return [
                        'id' => $id,
                        'filename' => $asset->filename ?? 'Deleted image',
                        'thumbnail_url' => $asset && ! $asset->trashed() && $thumb ? $storage->temporaryUrl($thumb->storage_key, now()->addMinutes(10)) : null,
                        'rights_status' => $asset->rights_status ?? 'unknown',
                        'status' => $asset && ! $asset->trashed() ? $asset->status : 'deleted',
                    ];
                }, $version->body['media_asset_ids']),
                'destinations' => array_map(fn (array $d): array => [
                    'social_account_id' => $d['social_account_id'],
                    'account_name' => $accounts->get($d['social_account_id'])->display_name ?? 'Disconnected account',
                    'provider' => $accounts->get($d['social_account_id'])->provider_key ?? 'unknown',
                    'text_override' => $d['text_override'],
                    'issues' => [...$validation['general'], ...($validation['destinations'][$d['social_account_id']] ?? [])],
                ], $version->body['destinations']),
                'change_summary' => $version->change_summary,
                'brand_profile_version' => $version->brand_profile_version_id
                    ? BrandProfileVersion::query()->whereKey($version->brand_profile_version_id)->value('version')
                    : null,
                'created_by' => $version->creator?->name,
                'created_at' => $version->created_at->toIso8601String(),
            ],
            'versions' => $item->versions->sortByDesc('version_number')->values()->map(fn (ContentVersion $v): array => [
                'id' => $v->id, 'version_number' => $v->version_number, 'created_by' => $v->creator?->name,
                'created_at' => $v->created_at->toIso8601String(), 'change_summary' => $v->change_summary,
            ])->all(),
            'approvals' => $approvals->map(fn (ContentApproval $a): array => [
                'id' => $a->id, 'version_number' => $a->version->version_number, 'status' => $a->status,
                'requested_by' => $a->requester?->name, 'reviewer' => $a->reviewer?->name, 'assigned_to' => $a->assignee?->name, 'comment' => $a->comment,
                'created_at' => $a->created_at->toIso8601String(), 'decided_at' => $a->decided_at?->toIso8601String(),
            ])->all(),
            'destinations' => $item->destinations->where('status', '!=', D::CANCELLED)->sortByDesc('created_at')->values()
                ->map(fn (D $d): array => [
                    'id' => $d->id,
                    'version_number' => $d->version->version_number,
                    'social_account_id' => $d->social_account_id,
                    'account_name' => $d->account->display_name,
                    'provider' => $d->account->provider_key,
                    'status' => $d->status,
                    'scheduled_at' => $d->scheduled_at->toIso8601String(),
                    'timezone' => $d->timezone,
                    'published_at' => $d->published_at?->toIso8601String(),
                    'provider_url' => $d->provider_url,
                    'attempts' => $d->attempt_count,
                    'last_error' => $d->last_error,
                    'can_retry' => $ctx->can('content.publish') && in_array($d->status, [D::FAILED, D::NEEDS_REAUTH], true) && $d->content_version_id === $item->current_version_id,
                    'can_check' => $ctx->can('content.publish') && in_array($d->status, [D::UNKNOWN_OUTCOME, D::PROVIDER_PROCESSING], true),
                ])->all(),
            'permissions' => [
                'edit' => $ctx->can('content.edit') && ! $inFlight,
                'submit' => $ctx->can('content.edit') && in_array($item->status, [ContentStatus::DRAFT, ContentStatus::CHANGES_REQUESTED], true) && ! $hasErrors,
                'approve' => $ctx->can('content.approve') && in_array($item->status, [ContentStatus::DRAFT, ContentStatus::IN_REVIEW, ContentStatus::CHANGES_REQUESTED], true) && ! $selfBlocked && ! $hasErrors,
                'schedule' => $ctx->can('content.publish') && in_array($item->status, [ContentStatus::APPROVED, ContentStatus::SCHEDULED], true),
                'delete' => $ctx->can('content.delete') && ! $inFlight,
            ],
            'created_at' => $item->created_at->toIso8601String(),
            'updated_at' => $item->updated_at->toIso8601String(),
        ];
    }
}
