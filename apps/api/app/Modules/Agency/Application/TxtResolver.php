<?php

declare(strict_types=1);

namespace App\Modules\Agency\Application;

interface TxtResolver
{
    /** @return list<string> the TXT record values published at this name */
    public function txt(string $name): array;
}
