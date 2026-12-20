<?php

declare(strict_types=1);

return [
    // 1 credit = 1,000 micro-dollars = USD 0.001. Money is integers, never floats (BILLING.md §3).
    'credit_usd_micros' => 1000,

    // Which payment gateway new USD/default checkouts use: simulated (local and tests) or stripe.
    'gateway' => env('BILLING_GATEWAY', 'simulated'),

    // Days before a prepaid (bKash/Nagad) subscription expires to send a renewal reminder.
    'renewal_reminder_days' => (int) env('BILLING_RENEWAL_REMINDER_DAYS', 5),

    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'api_base' => env('STRIPE_API_BASE', 'https://api.stripe.com'),
        'automatic_tax' => (bool) env('STRIPE_AUTOMATIC_TAX', false),
        'webhook_tolerance_seconds' => 300,
    ],

    // bKash Tokenized Checkout (BDT, prepaid per period — no auto-debit without Agreement approval).
    'bkash' => [
        'api_base' => env('BKASH_API_BASE', 'https://tokenized.sandbox.bka.sh/v1.2.0-beta'),
        'app_key' => env('BKASH_APP_KEY'),
        'app_secret' => env('BKASH_APP_SECRET'),
        'username' => env('BKASH_USERNAME'),
        'password' => env('BKASH_PASSWORD'),
        'webhook_secret' => env('BKASH_WEBHOOK_SECRET'),
    ],

    // Nagad PGW Merchant API (BDT, prepaid per period — RSA signed & encrypted).
    'nagad' => [
        'api_base' => env('NAGAD_API_BASE', 'https://sandbox.mynagad.com:10080/remote-payment-gateway-1.0/api/dfs'),
        'merchant_id' => env('NAGAD_MERCHANT_ID'),
        'merchant_number' => env('NAGAD_MERCHANT_NUMBER'),
        'public_key' => env('NAGAD_PUBLIC_KEY'),
        'private_key' => env('NAGAD_PRIVATE_KEY'),
        'webhook_secret' => env('NAGAD_WEBHOOK_SECRET'),
    ],
];
