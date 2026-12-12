<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Identity\Domain\User;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lists and ends a user's browser sessions (database session driver). Raw session IDs are the
 * cookie secret, so clients only ever see a keyed hash of them.
 */
final class SessionManager
{
    public function __construct(private readonly AuditLog $audit) {}

    public static function publicId(string $sessionId): string
    {
        return substr(hash_hmac('sha256', $sessionId, (string) config('app.key')), 0, 32);
    }

    /** @return list<array{id: string, ip_address: string|null, user_agent: string|null, last_active_at: string, is_current: bool}> */
    public function list(User $user, string $currentSessionId): array
    {
        return array_values(DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->get()
            ->map(fn (object $row): array => [
                'id' => self::publicId((string) $row->id),
                'ip_address' => is_string($row->ip_address) ? $row->ip_address : null,
                'user_agent' => $row->user_agent !== null ? Str::limit((string) $row->user_agent, 300, '') : null,
                'last_active_at' => Carbon::createFromTimestamp((int) $row->last_activity)->toIso8601String(),
                'is_current' => hash_equals((string) $row->id, $currentSessionId),
            ])->all());
    }

    public function revoke(User $user, string $publicId, string $currentSessionId): void
    {
        $match = DB::table('sessions')->where('user_id', $user->id)->pluck('id')
            ->first(fn (string $id): bool => hash_equals(self::publicId($id), $publicId));

        if ($match === null) {
            throw new ApiException('not_found', 'The requested resource was not found.', 404);
        }
        if (hash_equals($match, $currentSessionId)) {
            throw new ApiException('session.is_current', 'Use sign out to end your current session.', 409);
        }

        DB::table('sessions')->where('id', $match)->delete();
        $this->audit->record('session.revoked', subject: $user);
    }

    public function revokeOthers(User $user, string $currentSessionId): void
    {
        $count = DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $currentSessionId)->delete();
        // Invalidate "remember me" cookies so ended sessions cannot silently come back.
        $user->setRememberToken(Str::random(60));
        $user->save();
        $this->audit->record('session.revoked_others', subject: $user, metadata: ['count' => $count]);
    }
}
