<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Domain;

enum WorkspaceType: string
{
    case Personal = 'personal';
    case Organization = 'organization';
    case Client = 'client';
}
