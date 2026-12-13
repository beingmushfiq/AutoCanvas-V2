<?php

declare(strict_types=1);

// Social connector settings (docs/INTEGRATIONS.md). A provider is connectable only when it is
// implemented, configured for this environment and its app review is complete.
return [
    // The test network is for development and automated tests; never in production.
    'test_network_enabled' => (bool) env('CONNECTOR_TEST_NETWORK_ENABLED', env('APP_ENV', 'production') !== 'production'),

    // OAuth redirect target. Defaults to the web origin so the session cookie is first-party
    // (Vite proxies /api in development).
    'callback_base_url' => env('CONNECTOR_CALLBACK_BASE_URL', env('WEB_APP_URL', 'http://localhost:5173')),

    'state_ttl_minutes' => 10,
    // Refresh tokens this long before they expire (scheduled job + on demand).
    'refresh_ahead_minutes' => 15,
    // Capabilities are re-inspected at least this often.
    'capability_ttl_hours' => 24,

    // Planned real networks. Each stays unavailable until its adapter exists and its developer
    // app has passed review for this environment (X-003). Order = display order.
    'planned' => [
        'facebook' => 'Facebook Pages',
        'instagram' => 'Instagram',
        'linkedin' => 'LinkedIn',
        'tiktok' => 'TikTok',
        'youtube' => 'YouTube',
        'x' => 'X',
        'threads' => 'Threads',
        'pinterest' => 'Pinterest',
    ],
];
