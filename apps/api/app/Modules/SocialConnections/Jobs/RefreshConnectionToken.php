<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Jobs;

use App\Modules\SocialConnections\Application\CredentialManager;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Refreshes one connection's token ahead of expiry. Carries only the id, never a token. */
final class RefreshConnectionToken implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function __construct(public readonly string $connectionId) {}

    public function uniqueId(): string
    {
        return $this->connectionId;
    }

    public function handle(CredentialManager $credentials): void
    {
        $connection = SocialConnection::query()->find($this->connectionId);
        if (! $connection || $connection->status !== SocialConnection::ACTIVE) {
            return;
        }
        try {
            $credentials->accessToken($connection); // refreshes when due
        } catch (ApiException) {
            // Already marked as needing reauthorization; the user has been notified.
        }
    }
}
