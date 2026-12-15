<?php

declare(strict_types=1);

namespace App\Modules\Agency\Application;

final class DnsTxtResolver implements TxtResolver
{
    public function txt(string $name): array
    {
        $records = @dns_get_record($name, DNS_TXT);
        if ($records === false) {
            return [];
        }
        $values = [];
        foreach ($records as $record) {
            if (is_string($record['txt'] ?? null)) {
                $values[] = $record['txt'];
            }
        }

        return $values;
    }
}
