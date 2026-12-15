<?php

declare(strict_types=1);

namespace App\Modules\Ai\Application;

/** Splits model output into variants and checks each against brand rules and destination limits. */
final class OutputChecker
{
    /**
     * @param  array<string, mixed>  $profile  approved brand profile
     * @param  list<string>  $sourceUrls  links the model may cite
     * @return list<array{text: string, issues: list<array{code: string, message: string}>}>
     */
    public function check(string $raw, int $variants, array $profile, ?int $maxLength, array $sourceUrls, bool $truncated): array
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/^\s*-{3,}\s*$/m', trim($raw)) ?: []), fn ($p) => $p !== ''));
        $parts = array_slice($parts, 0, max(1, $variants));
        $avoided = array_values(array_filter(array_map(fn ($t) => mb_strtolower(trim((string) $t)), $profile['voice']['avoided_terms'] ?? [])));

        return array_map(function (string $text) use ($avoided, $maxLength, $sourceUrls, $truncated): array {
            $issues = [];
            $lower = mb_strtolower($text);
            if ($maxLength !== null && mb_strlen($text) > $maxLength) {
                $issues[] = ['code' => 'too_long', 'message' => 'Longer than '.$maxLength.' characters.'];
            }
            foreach ($avoided as $term) {
                if (str_contains($lower, $term)) {
                    $issues[] = ['code' => 'avoided_term', 'message' => "Uses “{$term}”, which the brand avoids."];
                }
            }
            if (preg_match_all('#https?://[^\s)]+#i', $text, $m) > 0) {
                foreach ($m[0] as $url) {
                    if (! in_array(rtrim($url, '.,;'), $sourceUrls, true)) {
                        $issues[] = ['code' => 'unverified_link', 'message' => 'Contains a link that isn\'t from your sources: check it before posting.'];
                        break;
                    }
                }
            }
            // Testimonial-style claims are never invented (UGC_CREATION.md §4, AI_SYSTEM.md).
            if (preg_match('/\b(I|we)\s+(lost|gained|saved|earned|made|cured|healed|doubled|tripled)\b|\b(changed my life|life[- ]changing|five stars|5 stars|best (?:\w+ ){0,2}ever|works every time|guaranteed results)\b/i', $text) === 1) {
                $issues[] = ['code' => 'testimonial_claim', 'message' => 'Reads like a testimonial or result claim. Use it only if a real person said it and you can substantiate it.'];
            }
            if ($truncated) {
                $issues[] = ['code' => 'truncated', 'message' => 'The model stopped early; the text may be incomplete.'];
            }

            return ['text' => $text, 'issues' => $issues];
        }, $parts);
    }
}
