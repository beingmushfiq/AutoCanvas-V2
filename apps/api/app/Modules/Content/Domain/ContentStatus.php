<?php

declare(strict_types=1);

namespace App\Modules\Content\Domain;

/** Item-level status (Design.md §4.7). Each destination also has its own status. */
final class ContentStatus
{
    public const DRAFT = 'draft';

    public const IN_REVIEW = 'in_review';

    public const CHANGES_REQUESTED = 'changes_requested';

    public const APPROVED = 'approved';

    public const SCHEDULED = 'scheduled';

    public const PUBLISHING = 'publishing';

    public const PUBLISHED = 'published';

    public const PARTIALLY_PUBLISHED = 'partially_published';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';
}
