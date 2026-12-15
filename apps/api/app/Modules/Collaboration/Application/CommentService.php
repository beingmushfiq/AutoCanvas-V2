<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Collaboration\Domain\ContentComment;
use App\Modules\Collaboration\Notifications\MentionNotification;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Collection;

/** Comment threads on content with @mentions (E09-02). Comments are internal: never published. */
final class CommentService
{
    public function __construct(private readonly AuditLog $audit) {}

    /** @param list<string> $mentionIds */
    public function add(WorkspaceContext $ctx, ContentItem $item, string $body, array $mentionIds): ContentComment
    {
        $members = $this->membersWith($ctx, 'brand.view');
        $unknown = array_diff($mentionIds, $members->keys()->all());
        if ($unknown !== []) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['mention_ids' => ['Mention people who can see this workspace\'s content.']]]);
        }
        $comment = ContentComment::query()->create([
            'workspace_id' => $item->workspace_id, 'content_item_id' => $item->id,
            'version_number' => (int) $item->currentVersion()->value('version_number'),
            'author_id' => $ctx->user->id, 'body' => $body, 'mentions' => array_values(array_unique($mentionIds)),
        ]);
        $excerpt = mb_strlen($body) > 140 ? mb_substr($body, 0, 139).'…' : $body;
        foreach (array_unique($mentionIds) as $id) {
            if ($id !== $ctx->user->id) {
                $members->get($id)?->notify(new MentionNotification($item, $ctx->user->name, $excerpt));
            }
        }

        return $comment;
    }

    public function setResolved(WorkspaceContext $ctx, ContentComment $comment, bool $resolved): ContentComment
    {
        if ($comment->author_id !== $ctx->user->id && ! $ctx->can('content.edit')) {
            throw new ApiException('forbidden', 'Only the author or an editor can resolve this comment.', 403);
        }
        $comment->forceFill(['resolved_at' => $resolved ? now() : null, 'resolved_by' => $resolved ? $ctx->user->id : null])->save();

        return $comment;
    }

    public function delete(WorkspaceContext $ctx, ContentComment $comment): void
    {
        if ($comment->author_id !== $ctx->user->id) {
            throw new ApiException('forbidden', 'You can only delete your own comments.', 403);
        }
        $this->audit->record('content.comment_deleted', $ctx->workspace, $comment, ['content_id' => $comment->content_item_id]);
        $comment->delete();
    }

    /**
     * Active members holding a permission, keyed by user id.
     *
     * @return Collection<string, User>
     */
    public function membersWith(WorkspaceContext $ctx, string $permission): Collection
    {
        return WorkspaceMembership::query()->where('workspace_id', $ctx->workspace->id)->where('status', 'active')
            ->with(['user', 'roles.permissions'])->get()
            ->filter(fn (WorkspaceMembership $m) => in_array($permission, $m->permissionKeys(), true))
            ->mapWithKeys(fn (WorkspaceMembership $m) => [$m->user_id => $m->user]);
    }
}
