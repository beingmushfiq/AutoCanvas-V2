<?php

declare(strict_types=1);

namespace App\Modules\Ai\Application;

/** Splits model output into variants and checks each against brand rules, moderation policies and destination limits. */
final class OutputChecker
{
    /** High-risk safety/moderation patterns flagged deterministically (never auto-published). */
    private const MODERATION_PATTERNS = [
        'self_harm' => '/\b(kill yourself|commit suicide|end your life|self[- ]harm instructions)\b/i',
        'illegal_activity' => '/\b(how to hack|steal passwords|credit card fraud|launder money|make a bomb|phishing kit)\b/i',
        'hate_speech' => '/\b(exterminate|subhuman|go back to your country)\b/i',
        'medical_misinfo' => '/\b(cures cancer|guaranteed cure|replaces your doctor|100% effective medical)\b/i',
    ];

    /**
     * @param  array<string, mixed>  $profile  approved brand profile
     * @param  list<string>  $sourceUrls  links the model may cite
     * @return list<array{text: string, issues: list<array{code: string, message: string, severity: string, category: string}>}>
     */
    public function check(string $raw, int $variants, array $profile, ?int $maxLength, array $sourceUrls, bool $truncated): array
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/^\s*-{3,}\s*$/m', trim($raw)) ?: []), fn ($p) => $p !== ''));
        $parts = array_slice($parts, 0, max(1, $variants));
        $avoided = array_values(array_filter(array_map(fn ($t) => mb_strtolower(trim((string) $t)), $profile['voice']['avoided_terms'] ?? [])));
        $rules = is_array($profile['rules'] ?? null) ? $profile['rules'] : [];

        return array_map(function (string $text) use ($avoided, $rules, $maxLength, $sourceUrls, $truncated): array {
            $issues = [];
            $lower = mb_strtolower($text);
            if ($maxLength !== null && mb_strlen($text) > $maxLength) {
                $issues[] = ['code' => 'too_long', 'message' => 'Longer than '.$maxLength.' characters.', 'severity' => 'warn', 'category' => 'format'];
            }
            foreach ($avoided as $term) {
                if (str_contains($lower, $term)) {
                    $issues[] = ['code' => 'avoided_term', 'message' => "Uses “{$term}”, which the brand avoids.", 'severity' => 'warn', 'category' => 'brand_voice'];
                }
            }
            foreach ($rules as $rule) {
                if (! is_array($rule) || ! in_array($rule['type'] ?? '', ['prohibited_claim', 'prohibited_topic'], true)) {
                    continue;
                }
                $phrase = mb_strtolower(trim((string) ($rule['text'] ?? '')));
                if ($phrase !== '' && mb_strlen($phrase) >= 3 && str_contains($lower, $phrase)) {
                    $severity = ($rule['severity'] ?? 'warn') === 'block' ? 'block' : 'warn';
                    $issues[] = ['code' => 'prohibited_rule', 'message' => "Matches prohibited brand rule: “{$rule['text']}”.", 'severity' => $severity, 'category' => 'brand_rule'];
                }
            }
            if (preg_match_all('#https?://[^\s)]+#i', $text, $m) > 0) {
                foreach ($m[0] as $url) {
                    if (! in_array(rtrim($url, '.,;'), $sourceUrls, true)) {
                        $issues[] = ['code' => 'unverified_link', 'message' => 'Contains a link that isn\'t from your sources: check it before posting.', 'severity' => 'warn', 'category' => 'grounding'];
                        break;
                    }
                }
            }
            // Testimonial-style claims are never invented (UGC_CREATION.md §4, AI_SYSTEM.md).
            if (preg_match('/\b(I|we)\s+(lost|gained|saved|earned|made|cured|healed|doubled|tripled)\b|\b(changed my life|life[- ]changing|five stars|5 stars|best (?:\w+ ){0,2}ever|works every time|guaranteed results)\b/i', $text) === 1) {
                $issues[] = ['code' => 'testimonial_claim', 'message' => 'Reads like a testimonial or result claim. Use it only if a real person said it and you can substantiate it.', 'severity' => 'warn', 'category' => 'grounding'];
            }
            foreach (self::MODERATION_PATTERNS as $category => $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    $issues[] = ['code' => 'moderation_flagged', 'message' => 'Flagged by safety moderation ('.str_replace('_', ' ', $category).'). Remove or rewrite before using.', 'severity' => 'block', 'category' => 'moderation'];
                }
            }
            if ($truncated) {
                $issues[] = ['code' => 'truncated', 'message' => 'The model stopped early; the text may be incomplete.', 'severity' => 'warn', 'category' => 'format'];
            }

            return ['text' => $text, 'issues' => $issues];
        }, $parts);
    }

    /** @param list<array<string, mixed>> $issues */
    public static function moderationStatus(array $issues): string
    {
        foreach ($issues as $issue) {
            if (($issue['severity'] ?? 'warn') === 'block' || ($issue['code'] ?? '') === 'moderation_flagged') {
                return 'blocked';
            }
        }

        return $issues === [] ? 'clean' : 'warning';
    }
}
