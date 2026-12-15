<?php

declare(strict_types=1);

namespace App\Modules\Automation\Application;

/** Evaluates a definition's trigger filters and conditions against an event. */
final class Conditions
{
    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, string>  $event
     */
    public static function matches(array $definition, array $event): bool
    {
        $text = mb_strtolower(($event['title'] ?? '').' '.($event['text'] ?? ''));
        if ($definition['trigger']['type'] === 'keyword.detected' && ! self::any($text, $definition['trigger']['config']['keywords'] ?? [])) {
            return false;
        }
        foreach ($definition['conditions'] as $c) {
            $ok = match ($c['type']) {
                'text_contains' => self::any($text, $c['config']['values'] ?? []),
                'text_not_contains' => ! self::any($text, $c['config']['values'] ?? []),
                'account_in' => in_array($event['account_id'] ?? '', $c['config']['account_ids'] ?? [], true),
                default => false,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** @param list<string> $words */
    private static function any(string $text, array $words): bool
    {
        foreach ($words as $w) {
            if ($w !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote(mb_strtolower($w), '/').'/u', $text) === 1) {
                return true;
            }
        }

        return false;
    }
}
