<?php

declare(strict_types=1);

return [
    // Real networks publish only when explicitly enabled (and only after app review). The
    // simulated test network is always allowed outside production.
    'real_providers_enabled' => (bool) env('FEATURE_SOCIAL_PUBLISHING', false),
    'max_attempts' => 3,
    'max_status_checks' => 30,
    'claim_minutes' => 5,
    'max_schedule_days_ahead' => 365,
];
