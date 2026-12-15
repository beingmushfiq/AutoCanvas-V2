<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Jobs;

use App\Modules\SocialConnections\Application\AccountSync;
use App\Modules\SocialConnections\Application\CredentialManager;
use App\Modules\SocialConnections\Connectors\ConnectorException;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Re-reads accounts and permissions from the network before the stored check expires (D-061). */
final class RecheckConnection implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $uniqueFor = 600;

    public function __construct(public readonly string $connectionId)
    {
        $this->onQueue('sync');
    }

    public function uniqueId(): string
    {
        return $this->connectionId;
    }

    public function handle(CredentialManager $credentials, AccountSync $sync, ConnectorRegistry $registry): void
    {
        $connection = SocialConnection::query()->find($this->connectionId);
        if ($connection === null || $connection->status !== SocialConnection::ACTIVE) {
            return;
        }
        try {
            $sync->sync($connection, $registry->get($connection->provider_key), $credentials->accessToken($connection));
        } catch (ApiException|ConnectorException) {
            // Reauthorization is handled (and the person notified) by CredentialManager; stale checks stay stale.
        }
    }
}
