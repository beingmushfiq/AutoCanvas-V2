<?php

declare(strict_types=1);

namespace App\Modules\Collaboration\Http\Controllers;

use App\Modules\Collaboration\Application\CommentService;
use App\Modules\Collaboration\Application\NotificationPreferences;
use App\Modules\Collaboration\Domain\ContentComment;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

final class CollaborationController
{
    public function __construct(private readonly CommentService $comments, private readonly NotificationPreferences $preferences) {}

    public function index(WorkspaceContext $ctx, Workspace $workspace, ContentItem $content): JsonResponse
    {
        $rows = ContentComment::query()->where('content_item_id', $content->id)->with('author')->orderBy('created_at')->orderBy('id')->get();
        $names = User::query()->whereIn('id', $rows->pluck('mentions')->flatten()->unique()->all())->pluck('name', 'id');

        return new JsonResponse(['data' => $rows->map(fn (ContentComment $c) => self::comment($c, $ctx, $names->all()))->all()]);
    }

    public function store(Request $request, WorkspaceContext $ctx, Workspace $workspace, ContentItem $content): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:5000'],
            'mention_ids' => ['sometimes', 'array', 'max:20'],
            'mention_ids.*' => ['uuid', 'distinct'],
        ]);
        /** @var list<string> $mentions */
        $mentions = $data['mention_ids'] ?? [];
        $comment = $this->comments->add($ctx, $content, (string) $data['body'], $mentions);
        $names = User::query()->whereIn('id', $comment->mentions)->pluck('name', 'id');

        return new JsonResponse(['data' => self::comment($comment->load('author'), $ctx, $names->all())], 201);
    }

    public function update(Request $request, WorkspaceContext $ctx, Workspace $workspace, ContentItem $content, ContentComment $comment): JsonResponse
    {
        $resolved = (bool) $request->validate(['resolved' => ['required', 'boolean']])['resolved'];
        $comment = $this->comments->setResolved($ctx, $comment, $resolved);
        $names = User::query()->whereIn('id', $comment->mentions)->pluck('name', 'id');

        return new JsonResponse(['data' => self::comment($comment->load('author'), $ctx, $names->all())]);
    }

    public function destroy(WorkspaceContext $ctx, Workspace $workspace, ContentItem $content, ContentComment $comment): Response
    {
        $this->comments->delete($ctx, $comment);

        return response()->noContent();
    }

    /** People who can be mentioned, and those who can approve (for reviewer assignment). */
    public function people(WorkspaceContext $ctx): JsonResponse
    {
        $approvers = $this->comments->membersWith($ctx, 'content.approve')->keys()->all();
        $moderators = $this->comments->membersWith($ctx, 'inbox.moderate')->keys()->all();

        return new JsonResponse(['data' => $this->comments->membersWith($ctx, 'brand.view')->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'can_approve' => in_array($u->id, $approvers, true),
            'can_handle_inbox' => in_array($u->id, $moderators, true),
        ])->sortBy('name')->values()->all()]);
    }

    public function preferences(): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        return new JsonResponse(['data' => collect($this->preferences->for($user))->map(fn (array $p, string $type) => ['type' => $type, 'in_app' => $p[0], 'email' => $p[1]])->values()->all()]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'preferences' => ['required', 'array', 'max:20'],
            'preferences.*.type' => ['required', 'string', 'in:'.implode(',', array_keys(NotificationPreferences::TYPES))],
            'preferences.*.in_app' => ['required', 'boolean'],
            'preferences.*.email' => ['required', 'boolean'],
        ]);
        /** @var User $user */
        $user = Auth::user();
        $choices = [];
        foreach ($data['preferences'] as $p) {
            $choices[(string) $p['type']] = ['in_app' => (bool) $p['in_app'], 'email' => (bool) $p['email']];
        }
        $this->preferences->save($user, $choices);

        return $this->preferences();
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private static function comment(ContentComment $c, WorkspaceContext $ctx, array $names): array
    {
        return [
            'id' => $c->id,
            'body' => $c->body,
            'version_number' => $c->version_number,
            'author' => $c->author ? ['id' => $c->author->id, 'name' => $c->author->name] : null,
            'mentions' => array_map(fn (string $id) => ['id' => $id, 'name' => $names[$id] ?? 'Former member'], $c->mentions),
            'resolved' => $c->resolved_at !== null,
            'can_resolve' => $c->author_id === $ctx->user->id || $ctx->can('content.edit'),
            'can_delete' => $c->author_id === $ctx->user->id,
            'created_at' => $c->created_at->toIso8601String(),
        ];
    }

    public static function ensureComment(ContentItem $content, ContentComment $comment): void
    {
        if ($comment->content_item_id !== $content->id) {
            throw new ApiException('not_found', 'Not found.', 404);
        }
    }
}
