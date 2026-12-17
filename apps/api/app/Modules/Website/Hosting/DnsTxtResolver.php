<?php

declare(strict_types=1);

namespace App\Modules\Website\Hosting;

final class DnsTxtResolver implements TxtResolver
{
    public function txt(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT);

        return is_array($records) ? array_map(fn (array $r): string => (string) ($r['txt'] ?? ''), $records) : [];
    }
}
