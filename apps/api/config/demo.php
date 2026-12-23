<?php

declare(strict_types=1);

/*
 * Live demo sandboxes (D-235): one click on the landing page gives a visitor their own fictional
 * workspace for a day. Simulated providers are allowed only inside these workspaces, never in a
 * real one. Turnstile is used when both keys are set; otherwise a proof-of-work challenge.
 */
return [
    'enabled' => (bool) env('DEMO_ENABLED', true),
    'ttl_hours' => (int) env('DEMO_TTL_HOURS', 24),
    'per_ip_per_day' => (int) env('DEMO_PER_IP_PER_DAY', 3),
    'max_live' => (int) env('DEMO_MAX_LIVE', 200),
    // Leading zero hex digits the proof-of-work hash needs: 4 is about 65,000 hashes (well under a
    // second in a browser), enough to make scripted sandbox farming slow and pointless.
    'pow_difficulty' => (int) env('DEMO_POW_DIFFICULTY', 4),
    'challenge_ttl_seconds' => 300,
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET'),
        'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ],
];
