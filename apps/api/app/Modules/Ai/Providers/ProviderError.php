<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

use RuntimeException;

/** A provider failure with a message that is safe to show (never contains keys or raw responses). */
final class ProviderError extends RuntimeException
{
    public const AUTH = 'ai.provider_auth';

    public const REFUSED = 'ai.provider_refused';

    public const RATE_LIMITED = 'ai.provider_rate_limited';

    public const UNAVAILABLE = 'ai.provider_unavailable';

    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
