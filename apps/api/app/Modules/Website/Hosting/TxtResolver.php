<?php

declare(strict_types=1);

namespace App\Modules\Website\Hosting;

/** DNS TXT lookups for domain ownership proof. */
interface TxtResolver
{
    /** @return list<string> */
    public function txt(string $name): array;
}
