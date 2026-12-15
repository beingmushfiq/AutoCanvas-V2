<?php

declare(strict_types=1);

namespace App\Modules\Content\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Content\Domain\ContentApproval;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentStatus;
use App\Modules\Content\Domain\ContentVersion;
use App\Modules\Content\Notifications\ContentReviewNotification;
use App\Modules\Identity\Domain\User;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Drafts, immutable versions and the review workflow. State changes are explicit commands
 * (API_CONTRACT.md §5); approval binds to one exact version.
 */
final class ContentService
{
    public function __construct(private readonly ContentValidator $validator, private readonly AuditLog $audit) {}

    /** @param array<string, mixed> $data */
    public function create(WorkspaceContext $ctx, array $data): ContentItem
    {
        $brand = Brand::query()->where('workspace_id', $ctx->workspace->id)->whereKey((string) $data['brand_id'])->where('status', 'active')->first()
            ?? throw self::field('brand_id', 'Choose an active brand from this workspace.');
        $body = $this->body($ctx, $data, null);

        return DB::transaction(function () use ($ctx, $data, $brand, $body): ContentItem {
            $item = ContentItem::query()->create([
                'workspace_id' => $ctx->workspace->id,
                'brand_id' => $brand->id,
                'title' => (string) $data['title'],
                'created_by' => $ctx->user->id,
            ]);
            $this->newVersion($ctx, $item, $body, 1, null);
            $this->audit->record('content.created', $ctx->workspace, $item, ['title' => $item->title]);

            return $item;
        });
    }

    /** @param array<string, mixed> $data */
    public function saveVersion(WorkspaceContext $ctx, ContentItem $item, array $data): ContentItem
    {
        return DB::transaction(function () use ($ctx, $item, $data): ContentItem {
            $item = ContentItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $current = $item->currentVersion()->firstOrFail();
            if ($data['base_version_id'] !== $current->id) {
                throw new ApiException('content.version_conflict', 'This content changed since you opened it. Reload to see the latest version.', 409, [
                    'current_version' => $current->version_number,
                ]);
            }
            $this->assertNotPublishing($item);

            // Any edit is material: it ends the current approval and unstarted scheduling.
            $this->invalidateApprovals($current);
            $this->cancelPending($item, 'edited');

            if (isset($data['title'])) {
                $item->title = (string) $data['title'];
            }
            $this->newVersion($ctx, $item, $this->body($ctx, $data, $current), $current->version_number + 1, isset($data['change_summary']) ? (string) $data['change_summary'] : null);
            $item->status = ContentStatus::DRAFT;
            $item->save();
            $this->audit->record('content.version_saved', $ctx->workspace, $item, ['version' => $current->version_number + 1]);

            return $item;
        });
    }

    public function submit(WorkspaceContext $ctx, ContentItem $item, string $versionId, ?string $reviewerId = null): ContentItem
    {
        return DB::transaction(function () use ($ctx, $item, $versionId, $reviewerId): ContentItem {
            $item = $this->lockAtVersion($item, $versionId);
            if (! in_array($item->status, [ContentStatus::DRAFT, ContentStatus::CHANGES_REQUESTED], true)) {
                throw new ApiException('content.invalid_transition', 'Only drafts can be submitted for review.', 409);
            }
            $version = $item->currentVersion()->firstOrFail();
            $this->assertValid($item, $version);

            ContentApproval::query()->create([
                'workspace_id' => $item->workspace_id, 'content_version_id' => $version->id,
                'status' => 'pending', 'requested_by' => $ctx->user->id, 'assigned_to' => $this->reviewer($ctx, $reviewerId),
            ]);
            $item->update(['status' => ContentStatus::IN_REVIEW]);
            $this->audit->record('content.review_requested', $ctx->workspace, $item, ['version' => $version->version_number]);

            // A named reviewer is asked directly; otherwise every approver hears about it.
            $this->approvers($ctx)->filter(fn (User $u) => $reviewerId === null || $u->id === $reviewerId)
                ->each(fn (User $u) => $u->notify(new ContentReviewNotification('content.review_requested', $item, $ctx->user->name)));

            return $item;
        });
    }

    public function approve(WorkspaceContext $ctx, ContentItem $item, string $versionId, ?string $comment): ContentItem
    {
        return DB::transaction(function () use ($ctx, $item, $versionId, $comment): ContentItem {
            $item = $this->lockAtVersion($item, $versionId);
            if (! in_array($item->status, [ContentStatus::DRAFT, ContentStatus::IN_REVIEW, ContentStatus::CHANGES_REQUESTED], true)) {
                throw new ApiException('content.invalid_transition', 'This content isn\'t waiting for approval.', 409);
            }
            $version = $item->currentVersion()->firstOrFail();
            if ($version->created_by === $ctx->user->id && ! $ctx->workspace->allow_self_approval) {
                throw new ApiException('content.self_approval_forbidden', 'Someone else needs to approve content you wrote in this workspace.', 403);
            }
            $this->assertValid($item, $version);

            $this->decide($ctx, $version, 'approved', $comment);
            $item->update(['status' => ContentStatus::APPROVED]);
            $this->audit->record('content.approved', $ctx->workspace, $item, ['version' => $version->version_number, 'checksum' => $version->checksum]);
            $this->notifyAuthor($ctx, $item, $version, 'content.approved');

            return $item;
        });
    }

    public function requestChanges(WorkspaceContext $ctx, ContentItem $item, string $versionId, string $comment): ContentItem
    {
        return DB::transaction(function () use ($ctx, $item, $versionId, $comment): ContentItem {
            $item = $this->lockAtVersion($item, $versionId);
            if (! in_array($item->status, [ContentStatus::IN_REVIEW, ContentStatus::APPROVED], true)) {
                throw new ApiException('content.invalid_transition', 'Changes can only be requested on content in review or approved.', 409);
            }
            $version = $item->currentVersion()->firstOrFail();
            // Decide the pending request first, then end any earlier approval of this version.
            $this->decide($ctx, $version, 'changes_requested', $comment);
            $version->approvals()->where('status', 'approved')->update(['status' => 'invalidated']);
            $this->cancelPending($item, 'changes_requested');
            $item->update(['status' => ContentStatus::CHANGES_REQUESTED]);
            $this->audit->record('content.changes_requested', $ctx->workspace, $item, ['version' => $version->version_number]);
            $this->notifyAuthor($ctx, $item, $version, 'content.changes_requested');

            return $item;
        });
    }

    public function delete(WorkspaceContext $ctx, ContentItem $item): void
    {
        DB::transaction(function () use ($ctx, $item): void {
            $item = ContentItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $this->assertNotPublishing($item);
            $this->cancelPending($item, 'deleted');
            $item->delete();
            $this->audit->record('content.deleted', $ctx->workspace, $item, ['title' => $item->title]);
        });
    }

    public function isApproved(ContentVersion $version): bool
    {
        return $version->approvals()->where('status', 'approved')->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{text: string, media_asset_ids: list<string>, destinations: list<array{social_account_id: string, text_override: string|null}>}
     */
    private function body(WorkspaceContext $ctx, array $data, ?ContentVersion $current): array
    {
        $previous = $current?->body;
        $media = array_values(array_unique(array_map('strval', (array) ($data['media_asset_ids'] ?? $previous['media_asset_ids'] ?? []))));
        if ($media !== [] && MediaAsset::query()->where('workspace_id', $ctx->workspace->id)->whereIn('id', $media)->count() !== count($media)) {
            throw self::field('media_asset_ids', 'Choose images from this workspace\'s library.');
        }

        $destinations = [];
        foreach ((array) ($data['destinations'] ?? $previous['destinations'] ?? []) as $d) {
            $destinations[(string) $d['social_account_id']] = [
                'social_account_id' => (string) $d['social_account_id'],
                'text_override' => isset($d['text_override']) && $d['text_override'] !== '' ? (string) $d['text_override'] : null,
            ];
        }
        if ($destinations !== [] && SocialAccount::query()->where('workspace_id', $ctx->workspace->id)->whereIn('id', array_keys($destinations))->count() !== count($destinations)) {
            throw self::field('destinations', 'Choose accounts connected to this workspace.');
        }

        return [
            'text' => (string) ($data['text'] ?? $previous['text'] ?? ''),
            'media_asset_ids' => $media,
            'destinations' => array_values($destinations),
        ];
    }

    /** @param array{text: string, media_asset_ids: list<string>, destinations: list<array{social_account_id: string, text_override: string|null}>} $body */
    private function newVersion(WorkspaceContext $ctx, ContentItem $item, array $body, int $number, ?string $summary): ContentVersion
    {
        $version = ContentVersion::query()->create([
            'workspace_id' => $item->workspace_id,
            'content_item_id' => $item->id,
            'version_number' => $number,
            'body' => $body,
            'checksum' => hash('sha256', (string) json_encode($body)),
            // The brand profile in force, so AI and reviewers can trace what this was based on.
            'brand_profile_version_id' => Brand::query()->whereKey($item->brand_id)->value('approved_profile_version_id'),
            'change_summary' => $summary,
            'created_by' => $ctx->user->id,
            'created_at' => now(),
        ]);
        $item->forceFill(['current_version_id' => $version->id])->save();

        return $version;
    }

    private function lockAtVersion(ContentItem $item, string $versionId): ContentItem
    {
        $locked = ContentItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
        if ($locked->current_version_id !== $versionId) {
            throw new ApiException('content.version_conflict', 'This content changed since you opened it. Reload to see the latest version.', 409);
        }

        return $locked;
    }

    private function assertValid(ContentItem $item, ContentVersion $version): void
    {
        $result = $this->validator->validate($item, $version);
        if (ContentValidator::hasErrors($result)) {
            throw new ApiException('content.invalid', 'Fix the problems shown for each account first.', 422, $result);
        }
    }

    private function assertNotPublishing(ContentItem $item): void
    {
        if ($item->destinations()->whereIn('status', PublishingDestination::IN_FLIGHT)->exists()) {
            throw new ApiException('content.publishing_in_progress', 'This content is being published right now. Wait until it finishes.', 409);
        }
    }

    private function invalidateApprovals(ContentVersion $version): void
    {
        $version->approvals()->whereIn('status', ['pending', 'approved'])->update(['status' => 'invalidated']);
    }

    private function cancelPending(ContentItem $item, string $reason): void
    {
        $item->destinations()->where('status', PublishingDestination::SCHEDULED)->update([
            'status' => PublishingDestination::CANCELLED, 'last_error_code' => "cancelled.{$reason}", 'last_error' => null,
        ]);
    }

    private function decide(WorkspaceContext $ctx, ContentVersion $version, string $status, ?string $comment): void
    {
        $pending = $version->approvals()->where('status', 'pending')->first();
        $values = ['status' => $status, 'reviewer_id' => $ctx->user->id, 'comment' => $comment, 'decided_at' => now()];
        $pending
            ? $pending->update($values)
            : ContentApproval::query()->create([...$values, 'workspace_id' => $version->workspace_id, 'content_version_id' => $version->id, 'requested_by' => $ctx->user->id]);
    }

    private function reviewer(WorkspaceContext $ctx, ?string $reviewerId): ?string
    {
        if ($reviewerId === null) {
            return null;
        }
        if (! $this->approvers($ctx)->contains(fn (User $u) => $u->id === $reviewerId)) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['reviewer_id' => ['Choose someone else in this workspace who can approve content.']]]);
        }

        return $reviewerId;
    }

    /** @return Collection<int, User> */
    private function approvers(WorkspaceContext $ctx): Collection
    {
        return WorkspaceMembership::query()->where('workspace_id', $ctx->workspace->id)->where('status', 'active')
            ->where('user_id', '!=', $ctx->user->id)->with(['user', 'roles.permissions'])->get()
            ->filter(fn (WorkspaceMembership $m) => in_array('content.approve', $m->permissionKeys(), true))
            ->map(fn (WorkspaceMembership $m) => $m->user)->values();
    }

    private function notifyAuthor(WorkspaceContext $ctx, ContentItem $item, ContentVersion $version, string $type): void
    {
        if ($version->created_by !== null && $version->created_by !== $ctx->user->id) {
            User::query()->find($version->created_by)?->notify(new ContentReviewNotification($type, $item, $ctx->user->name));
        }
    }

    private static function field(string $field, string $message): ApiException
    {
        return new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => [$field => [$message]]]);
    }
}
