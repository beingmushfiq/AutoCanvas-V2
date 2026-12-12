<?php

declare(strict_types=1);

namespace App\Shared\Http;

use Illuminate\Contracts\Pagination\CursorPaginator;

/** Standard cursor-page meta from docs/API_CONTRACT.md §7. */
final class CursorPage
{
    /**
     * @param  CursorPaginator<array-key, mixed>  $paginator
     * @return array{next_cursor: string|null, prev_cursor: string|null, per_page: int}
     */
    public static function meta(CursorPaginator $paginator): array
    {
        return [
            'next_cursor' => $paginator->nextCursor()?->encode(),
            'prev_cursor' => $paginator->previousCursor()?->encode(),
            'per_page' => $paginator->perPage(),
        ];
    }
}
