<?php

declare(strict_types=1);

namespace App\Modules\Website\Hosting;

use RuntimeException;

/** A hosting provider refused or failed a request; the message is safe to show. */
final class HostingFailure extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
