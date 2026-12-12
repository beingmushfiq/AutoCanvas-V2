<?php

declare(strict_types=1);

namespace App\Shared\Http\Errors;

use RuntimeException;

/**
 * Base for expected, client-facing API errors. Modules throw subclasses (or this class)
 * with a stable machine-readable code such as "content.version_conflict".
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details  Safe to show the client; never secrets or internals.
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $details = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}
