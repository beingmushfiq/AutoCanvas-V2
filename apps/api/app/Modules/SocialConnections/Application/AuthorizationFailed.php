<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Application;

use RuntimeException;

/** An OAuth callback that can't complete; the code is shown to the user as a friendly message. */
final class AuthorizationFailed extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?string $workspaceId = null)
    {
        parent::__construct($reason);
    }
}
