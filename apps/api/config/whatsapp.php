<?php

declare(strict_types=1);

/*
 * WhatsApp Business Platform policy as versioned configuration (WHATSAPP_AUTOMATION.md §3):
 * revalidate windows, limits and categories against Meta's current rules before launch.
 */
return [
    // simulated (local and tests) or meta (Cloud API).
    'provider' => env('WHATSAPP_PROVIDER', 'simulated'),
    'policy_version' => '2026-12',

    'meta' => [
        'graph_base' => env('WHATSAPP_GRAPH_BASE', 'https://graph.facebook.com'),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
    ],

    // Free-form replies are allowed for this long after the customer's last message.
    'service_window_hours' => 24,

    // Business-initiated (template) conversations per rolling 24 hours, by messaging tier.
    'tier_limits' => ['TIER_250' => 250, 'TIER_1K' => 1000, 'TIER_10K' => 10000, 'TIER_100K' => 100000, 'TIER_UNLIMITED' => null],

    // A marketing campaign won't message the same person again within this many days.
    'campaign_frequency_days' => 7,

    'categories' => ['marketing' => 'Marketing', 'utility' => 'Utility', 'authentication' => 'Authentication'],
    'consent_purposes' => ['marketing' => 'Marketing messages', 'utility' => 'Account and order updates', 'authentication' => 'Verification codes'],
    'consent_methods' => ['web_form' => 'Web form', 'in_person' => 'In person', 'inbound_keyword' => 'Replied with a keyword', 'paper' => 'Paper form', 'imported' => 'Imported with evidence'],

    // Exact replies that opt someone out at once; other phrasings are flagged for a person to check.
    'opt_out_keywords' => ['stop', 'stop all', 'unsubscribe', 'cancel', 'end', 'quit', 'opt out', 'optout'],
    'opt_in_keywords' => ['start', 'subscribe', 'unstop'],
    'possible_opt_out_patterns' => ['/\b(don\'?t|do not|stop)\b.{0,20}\b(message|text|contact|send)\b/i', '/\bremove me\b/i', '/\bno more (messages|texts)\b/i'],
];
