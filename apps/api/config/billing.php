<?php

declare(strict_types=1);

return [
    // 1 credit = 1,000 micro-dollars = USD 0.001. Money is integers, never floats (BILLING.md §3).
    'credit_usd_micros' => 1000,

    // Which payment gateway checkout uses: simulated (local and tests) or stripe.
    'gateway' => env('BILLING_GATEWAY', 'simulated'),

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'api_base' => env('STRIPE_API_BASE', 'https://api.stripe.com'),
        'automatic_tax' => (bool) env('STRIPE_AUTOMATIC_TAX', false),
        'webhook_tolerance_seconds' => 300,
    ],
];
