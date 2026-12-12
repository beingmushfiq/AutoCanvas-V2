<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Domain\User;
use App\Shared\Http\CursorPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;

final class NotificationController
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $page = $user->notifications()->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(20);

        return new JsonResponse([
            'data' => collect($page->items())->map(fn (DatabaseNotification $n): array => [
                'id' => $n->id,
                'type' => $n->type,
                'data' => (object) $n->data,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'meta' => [...CursorPage::meta($page), 'unread_count' => $user->unreadNotifications()->count()],
        ]);
    }

    public function read(Request $request, string $notification): Response
    {
        // Scoped to the caller: another user's notification ID is simply not found.
        $this->user($request)->notifications()->whereKey($notification)->firstOrFail()->markAsRead();

        return response()->noContent();
    }

    public function readAll(Request $request): Response
    {
        $this->user($request)->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
