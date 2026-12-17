<?php

declare(strict_types=1);

/*
 * Website Studio (WEBSITE_STUDIO.md). Sites are composed from validated blocks and rendered to
 * static files by AutoCanvas; no customer code runs on our servers.
 */
return [
    // Hosting providers a project may use. "simulated" serves releases from AutoCanvas itself for
    // local use and tests; "netlify" deploys zip releases through the Netlify API.
    'providers' => array_values(array_filter(explode(',', (string) env('WEBSITE_PROVIDERS', 'simulated,netlify')))),

    'netlify' => [
        'api_base' => env('NETLIFY_API_BASE', 'https://api.netlify.com/api/v1'),
    ],

    // Where the public form endpoint and the simulated host are reached from the internet.
    'public_api_url' => env('WEBSITE_PUBLIC_API_URL', rtrim((string) env('APP_URL', 'http://localhost:8000'), '/').'/api/v1'),

    'limits' => [
        'pages' => 60,
        'sections_per_page' => 30,
        'release_bytes' => 50 * 1024 * 1024,
        'form_fields' => 15,
        'submissions_per_form_per_day' => 500,
    ],

    // Domain ownership: a TXT record at _autocanvas.<hostname> with this value prefix.
    'verification' => [
        'record_prefix' => '_autocanvas',
        'value_prefix' => 'autocanvas-verify=',
        'token_hours' => 72,
    ],

    'site_types' => ['business', 'landing', 'portfolio', 'event', 'nonprofit', 'personal'],

    'fonts' => [
        'sans' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
        'serif' => 'Georgia, Cambria, "Times New Roman", Times, serif',
        'rounded' => 'ui-rounded, "SF Pro Rounded", "Arial Rounded MT Bold", system-ui, sans-serif',
        'mono' => 'ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace',
    ],

    'default_theme' => [
        'primary' => '#0F6E5C', 'accent' => '#C2410C', 'background' => '#FFFFFF', 'text' => '#1F2933',
        'font_heading' => 'sans', 'font_body' => 'sans', 'radius' => 'small', 'width' => 'normal',
    ],
];
