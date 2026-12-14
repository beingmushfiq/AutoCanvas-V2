<?php

declare(strict_types=1);

namespace App\Modules\Feed\Fetching;

use RuntimeException;

/** The fetch was refused or failed; the message is safe to show to people. */
final class UnsafeFetch extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
