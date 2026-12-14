<?php

declare(strict_types=1);

namespace App\Modules\Feed\Application;

/** Turns untrusted markup into short plain text. */
final class Text
{
    public static function plain(?string $html, int $max = 500): ?string
    {
        if ($html === null) {
            return null;
        }
        $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html) ?? '';
        $text = preg_replace('#<\s*(br|/p|/div|/li|/h\d)\b[^>]*>#i', ' ', $text) ?? '';
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            return null;
        }

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }

    /** Only absolute http(s) links are kept. */
    public static function url(?string $url): ?string
    {
        $url = trim((string) $url);

        return preg_match('#^https?://[^\s]+$#i', $url) === 1 && strlen($url) <= 2048 ? $url : null;
    }

    /**
     * @param  list<string>  $candidates
     * @return list<string>
     */
    public static function topics(array $candidates, ?string $text): array
    {
        if ($text !== null && preg_match_all('/(?:^|\s)#([\p{L}\p{N}_]{2,40})/u', $text, $m) > 0) {
            $candidates = [...$candidates, ...$m[1]];
        }
        $out = [];
        foreach ($candidates as $c) {
            $c = mb_strtolower(trim($c));
            if ($c !== '' && mb_strlen($c) <= 40 && ! in_array($c, $out, true)) {
                $out[] = $c;
            }
        }

        return array_slice($out, 0, 8);
    }
}
