<?php

declare(strict_types=1);

namespace App\Modules\LocalPresence\Application;

/**
 * Checks a review reply before approval (LOCAL_PRESENCE_AND_REPUTATION.md §4): no personal
 * data, no incentives or requests to change a review, no links, within Google's length limit.
 * Errors block approval; warnings are shown.
 */
final class ReplyPolicy
{
    /** @return list<array{code: string, severity: string, message: string}> */
    public static function check(string $text): array
    {
        $issues = [];
        $add = function (string $code, string $severity, string $message) use (&$issues): void {
            $issues[] = ['code' => $code, 'severity' => $severity, 'message' => $message];
        };
        $max = (int) config('gbp.reply_max_length');
        if (trim($text) === '') {
            $add('empty', 'error', 'Write the reply first.');
        }
        if (mb_strlen($text) > $max) {
            $add('too_long', 'error', "Replies can be at most {$max} characters.");
        }
        if (preg_match('/(discount|voucher|coupon|free (drink|coffee|meal|gift)|refund|gift card|in exchange)/i', $text) === 1) {
            $add('incentive', 'error', 'Don\'t offer discounts, refunds or gifts in a public reply. Offer to talk to them directly instead.');
        }
        if (preg_match('/(change|update|edit|remove|delete|take down)\s+(your|the|this)\s+(review|rating)|(raise|increase)\s+(your|the)\s+(rating|stars)/i', $text) === 1) {
            $add('review_change', 'error', 'Never ask a customer to change or remove their review.');
        }
        if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text) === 1) {
            $add('email', 'warning', 'Contains an email address. Make sure it\'s your business address, not the customer\'s.');
        }
        if (preg_match('/\+?\d[\d\s().-]{7,}\d/', $text) === 1) {
            $add('phone', 'warning', 'Contains a phone number. Make sure it\'s your business number, not the customer\'s.');
        }
        if (preg_match('#https?://|www\.#i', $text) === 1) {
            $add('link', 'error', 'Links aren\'t allowed in review replies.');
        }

        return $issues;
    }

    /** @param list<array{severity: string}> $issues */
    public static function blocked(array $issues): bool
    {
        return array_filter($issues, fn (array $i): bool => $i['severity'] === 'error') !== [];
    }
}
