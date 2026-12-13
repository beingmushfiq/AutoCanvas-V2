<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

use RuntimeException;

/** A normalized provider failure (INTEGRATIONS.md §4 normalizeError). Messages never contain secrets. */
final class ConnectorException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly bool $retryable = false,
        public readonly bool $needsReauthorization = false,
    ) {
        parent::__construct($message);
    }
}
