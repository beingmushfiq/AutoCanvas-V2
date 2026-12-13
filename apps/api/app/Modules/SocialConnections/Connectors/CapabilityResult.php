<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

final class CapabilityResult
{
    public const AVAILABLE = 'available';

    public const UNAVAILABLE = 'unavailable';

    public const APPROVAL_REQUIRED = 'approval_required';

    public const SCOPE_MISSING = 'scope_missing';

    public const ACCOUNT_INELIGIBLE = 'account_ineligible';

    public const DEGRADED = 'temporarily_degraded';

    public const UNKNOWN = 'unknown';

    /** @param list<string> $requiredScopes */
    public function __construct(
        public readonly string $key,
        public readonly string $status,
        public readonly ?string $reason = null,
        public readonly array $requiredScopes = [],
    ) {}
}
