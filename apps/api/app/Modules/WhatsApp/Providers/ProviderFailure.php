<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Providers;

use RuntimeException;

/** The provider refused or failed a request. */
final class ProviderFailure extends RuntimeException
{
    public function __construct(string $message, public readonly string $providerCode = 'provider_error', public readonly bool $retryable = false)
    {
        parent::__construct($message);
    }
}
