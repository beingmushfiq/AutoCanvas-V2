<?php

declare(strict_types=1);

namespace App\Modules\Identity\Application;

/**
 * Links in emails point at the web app. Secrets travel in the URL fragment (#...), which
 * browsers never send to servers, so they stay out of access logs and Referer headers.
 */
final class WebAppUrl
{
    /** @param array<string, string> $fragment */
    public static function to(string $path, array $fragment = []): string
    {
        $base = rtrim((string) config('app.web_url'), '/');

        return $base.'/'.ltrim($path, '/').($fragment === [] ? '' : '#'.http_build_query($fragment));
    }
}
