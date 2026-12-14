<?php

declare(strict_types=1);

namespace App\Modules\Feed\Fetching;

interface HostResolver
{
    /** @return list<string> every IPv4 and IPv6 address the host resolves to */
    public function resolve(string $host): array;
}
