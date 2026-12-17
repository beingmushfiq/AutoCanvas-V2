<?php

declare(strict_types=1);

namespace App\Shared\Health;

use App\Modules\Media\Application\MediaStorage;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Probes the dependencies the API cannot serve without. Results expose only check names and
 * states; failure reasons go to the log, never to the (unauthenticated) response.
 */
final class ReadinessCheck
{
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly CacheManager $cache,
        private readonly LoggerInterface $logger,
        private readonly MediaStorage $storage,
        private readonly QueueFactory $queue,
    ) {}

    /**
     * @return array<string, bool> check name => available
     */
    public function run(): array
    {
        return [
            'database' => $this->probe('database', function (): void {
                $this->db->connection()->select('select 1');
            }),
            'cache' => $this->probe('cache', function (): void {
                $store = $this->cache->store();
                $key = 'health:ready:'.Str::random(12);
                $store->put($key, '1', 10);
                $ok = $store->get($key) === '1';
                $store->forget($key);
                if (! $ok) {
                    throw new \RuntimeException('Cache round-trip returned an unexpected value.');
                }
            }),
            'storage' => $this->probe('storage', function (): void {
                if (! $this->storage->ping()) {
                    throw new \RuntimeException('Media storage did not respond.');
                }
            }),
            'queue' => $this->probe('queue', function (): void {
                // Resolving the default connection and asking its depth round-trips to the
                // backing store (database/redis), proving workers have something to read from.
                $this->queue->connection()->size();
            }),
        ];
    }

    private function probe(string $name, callable $check): bool
    {
        try {
            $check();

            return true;
        } catch (Throwable $e) {
            $this->logger->warning('Readiness check failed', [
                'check' => $name,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
