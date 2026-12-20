<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Contracts;

/**
 * Dynamic capability states exposed to the UI and enforced server-side.
 * Never advertise an unavailable or unapproved capability as active.
 */
enum CapabilityState: string
{
    case Available = 'AVAILABLE';
    case Limited = 'LIMITED';
    case ReadOnly = 'READ_ONLY';
    case RequiresApproval = 'REQUIRES_APPROVAL';
    case RequiresAccountSetup = 'REQUIRES_ACCOUNT_SETUP';
    case Unavailable = 'UNAVAILABLE';
    case Deprecated = 'DEPRECATED';
    case TemporarilyDisabled = 'TEMPORARILY_DISABLED';

    public function allowsWrite(): bool
    {
        return $this === self::Available || $this === self::Limited;
    }

    public function allowsRead(): bool
    {
        return $this === self::Available || $this === self::Limited || $this === self::ReadOnly;
    }
}
