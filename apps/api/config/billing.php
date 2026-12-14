<?php

declare(strict_types=1);

return [
    // 1 credit = 1,000 micro-dollars = USD 0.001. Money is integers, never floats (BILLING.md §3).
    'credit_usd_micros' => 1000,

    // Trial allowance until plans exist (Stage 10): granted each calendar month (UTC); unused credits expire.
    'monthly_allowance' => (int) env('BILLING_MONTHLY_ALLOWANCE', 2500),
];
