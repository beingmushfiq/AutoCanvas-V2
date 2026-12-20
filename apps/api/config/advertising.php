<?php

declare(strict_types=1);

/*
 * Official advertising provider configuration (Track 3 — Phase B).
 *
 * Credentials are NEVER committed to source control. Missing credentials keep
 * a provider honestly in `awaiting_credentials` state — AutoCanvas never
 * substitutes simulated accounts, fake metrics, or mock adapters in runtime.
 */
return [
    'providers' => [
        'meta' => [
            'name' => 'Meta Ads',
            'api_version' => (string) env('META_ADS_API_VERSION', 'v27.0'),
            'hierarchy' => 'Campaign → Ad Set → Ad → Creative',
            'docs_url' => 'https://developers.facebook.com/documentation/ads-commerce/marketing-api/',
            'app_id' => env('META_ADS_APP_ID'),
            'app_secret' => env('META_ADS_APP_SECRET'),
            'redirect_uri' => env('META_ADS_REDIRECT_URI'),
            'webhook_verify_token' => env('META_ADS_WEBHOOK_VERIFY_TOKEN'),
            'required_env' => ['META_ADS_APP_ID', 'META_ADS_APP_SECRET', 'META_ADS_REDIRECT_URI'],
            'access_approved' => (bool) env('META_ADS_ACCESS_APPROVED', false),
            'limitations' => [
                'v27.0 rejects country/location_spec inside lookalike_spec.',
                'IG Explore Feed, Messenger Stories, and poll_spec were removed in v26.0.',
                'Billing payment methods are managed in Meta Business Manager only.',
                'Special Ad Categories enforce mandatory targeting restrictions.',
            ],
        ],
        'google' => [
            'name' => 'Google Ads',
            'api_version' => (string) env('GOOGLE_ADS_API_VERSION', 'v26'),
            'hierarchy' => 'Customer → Campaign → Ad Group / Asset Group → Ad / Asset',
            'docs_url' => 'https://developers.google.com/google-ads/api/docs/campaigns',
            'client_id' => env('GOOGLE_ADS_CLIENT_ID'),
            'client_secret' => env('GOOGLE_ADS_CLIENT_SECRET'),
            'cloud_project_id' => env('GOOGLE_ADS_CLOUD_PROJECT_ID'),
            'redirect_uri' => env('GOOGLE_ADS_REDIRECT_URI'),
            'required_env' => ['GOOGLE_ADS_CLIENT_ID', 'GOOGLE_ADS_CLIENT_SECRET', 'GOOGLE_ADS_CLOUD_PROJECT_ID', 'GOOGLE_ADS_REDIRECT_URI'],
            'access_approved' => (bool) env('GOOGLE_ADS_ACCESS_APPROVED', false),
            'limitations' => [
                'Uses Google Cloud Project-level API access (legacy developer tokens sunset Sept 9, 2026).',
                'Performance Max uses Asset Groups rather than conventional Ad Groups.',
                'Offline/first-party conversions migrate to Google Data Manager API.',
                'Account billing setup is managed in Google Ads UI.',
            ],
        ],
        'tiktok' => [
            'name' => 'TikTok Ads',
            'api_version' => (string) env('TIKTOK_ADS_API_VERSION', 'v1.3 / Smart+'),
            'hierarchy' => 'Business Center → Advertiser → Smart+ / Campaign → Ad Group → Ad',
            'docs_url' => 'https://business-api.tiktok.com/portal/docs/marketing-api/v2.0',
            'app_id' => env('TIKTOK_ADS_APP_ID'),
            'app_secret' => env('TIKTOK_ADS_APP_SECRET'),
            'redirect_uri' => env('TIKTOK_ADS_REDIRECT_URI'),
            'required_env' => ['TIKTOK_ADS_APP_ID', 'TIKTOK_ADS_APP_SECRET', 'TIKTOK_ADS_REDIRECT_URI'],
            'access_approved' => (bool) env('TIKTOK_ADS_ACCESS_APPROVED', false),
            'limitations' => [
                'From Jan 1, 2027 legacy manual create/copy endpoints stop supporting non-Search Sales, App Promotion, and Lead Generation.',
                'Affected workflows must target TikTok Upgraded Smart+ APIs.',
                'Spark Ads require authorized organic post codes.',
                'Billing payment methods are managed in TikTok Business Center.',
            ],
        ],
        'linkedin' => [
            'name' => 'LinkedIn Ads',
            'api_version' => (string) env('LINKEDIN_ADS_API_VERSION', '202611'),
            'hierarchy' => 'Sponsored Account → Campaign Group → Campaign → Creative',
            'docs_url' => 'https://learn.microsoft.com/en-us/linkedin/marketing/integrations/ads/ads-overview',
            'client_id' => env('LINKEDIN_ADS_CLIENT_ID'),
            'client_secret' => env('LINKEDIN_ADS_CLIENT_SECRET'),
            'redirect_uri' => env('LINKEDIN_ADS_REDIRECT_URI'),
            'required_env' => ['LINKEDIN_ADS_CLIENT_ID', 'LINKEDIN_ADS_CLIENT_SECRET', 'LINKEDIN_ADS_REDIRECT_URI'],
            'access_approved' => (bool) env('LINKEDIN_ADS_ACCESS_APPROVED', false),
            'lead_sync_approved' => (bool) env('LINKEDIN_LEAD_SYNC_APPROVED', false),
            'limitations' => [
                'LinkedIn does not offer a Billing API; billing is managed in Campaign Manager only.',
                'Lead Sync API (r_marketing_leadgen_automation) requires separate Standard-tier approval.',
                'Monthly API versions sunset on a rolling schedule (pin LinkedIn-Version header).',
            ],
        ],
    ],
];
