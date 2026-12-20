<?php

declare(strict_types=1);

/*
 * Commercial configuration (BILLING.md §1–§2). Features never hard-code limits: they ask
 * Entitlements, which reads this file. Prices are PLACEHOLDERS until commercial validation (D-003)
 * and are shown as such. A limit of null means unlimited. Money is integer minor units (cents / paisa).
 */
return [
    'default' => 'free',
    'currency' => 'USD',
    'currencies' => ['USD', 'BDT'],
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 7),

    // What each entitlement is called and what to do when it runs out.
    'labels' => [
        'seats' => ['label' => 'Team members', 'unit' => 'members', 'next' => 'Remove someone or upgrade the plan to invite more people.'],
        'brands' => ['label' => 'Brands', 'unit' => 'brands', 'next' => 'Archive a brand or upgrade the plan to add another.'],
        'social_accounts' => ['label' => 'Connected accounts', 'unit' => 'accounts', 'next' => 'Disconnect an account or upgrade the plan to connect more.'],
        'posts_per_month' => ['label' => 'Scheduled posts per month', 'unit' => 'posts', 'next' => 'Schedule it for next month or upgrade the plan.'],
        'monthly_ai_credits' => ['label' => 'AI credits per month', 'unit' => 'credits', 'next' => 'Buy more credits or upgrade the plan.'],
        'active_workflows' => ['label' => 'Active automations', 'unit' => 'workflows', 'next' => 'Pause another workflow or upgrade the plan.'],
        'analytics_history_days' => ['label' => 'Analytics history', 'unit' => 'days', 'next' => 'Upgrade the plan to see further back.'],
        'client_workspaces' => ['label' => 'Client workspaces', 'unit' => 'clients', 'next' => 'Release a client or upgrade the plan.'],
        'client_ai_credits' => ['label' => 'AI credits to share with clients each month', 'unit' => 'credits', 'next' => 'Lower another client\'s allotment or upgrade the plan.'],
        'white_label' => ['label' => 'White-label branding and domain', 'unit' => null, 'next' => 'Available on the Agency plan.'],
        // Advertising suite entitlements (Track 3). Never grant API capabilities the provider has not approved.
        'ad_accounts' => ['label' => 'Connected advertiser accounts', 'unit' => 'accounts', 'next' => 'Disconnect an advertiser account or upgrade the plan.'],
        'active_ad_campaigns' => ['label' => 'Active ad campaigns', 'unit' => 'campaigns', 'next' => 'Pause an active campaign or upgrade the plan.'],
        'ad_automation_rules' => ['label' => 'Advertising automation rules', 'unit' => 'rules', 'next' => 'Disable a rule or upgrade the plan.'],
        'ad_ai_optimization' => ['label' => 'AI advertising optimization', 'unit' => null, 'next' => 'Available on Pro and Agency plans.'],
        'ad_history_days' => ['label' => 'Advertising reporting history', 'unit' => 'days', 'next' => 'Upgrade the plan to access longer reporting history.'],
    ],

    'plans' => [
        'free' => [
            'name' => 'Free', 'description' => 'For trying AutoCanvas on your own.', 'public' => true, 'placeholder' => true,
            'prices' => ['month' => 0, 'year' => 0], 'prices_bdt' => ['month' => 0, 'year' => 0],
            'stripe_prices' => ['month' => null, 'year' => null],
            'entitlements' => [
                'seats' => 5, 'brands' => 3, 'social_accounts' => 6, 'posts_per_month' => 60,
                'monthly_ai_credits' => (int) env('BILLING_MONTHLY_ALLOWANCE', 2500), 'active_workflows' => 2,
                'analytics_history_days' => 30, 'client_workspaces' => 0, 'client_ai_credits' => 0, 'white_label' => false,
                'ad_accounts' => 0, 'active_ad_campaigns' => 0, 'ad_automation_rules' => 0, 'ad_ai_optimization' => false, 'ad_history_days' => 0,
            ],
        ],
        'creator' => [
            'name' => 'Creator', 'description' => 'For creators and freelancers publishing every day.', 'public' => true, 'placeholder' => true,
            'prices' => ['month' => 1900, 'year' => 19000], 'prices_bdt' => ['month' => 190000, 'year' => 1900000],
            'stripe_prices' => ['month' => env('STRIPE_PRICE_CREATOR_MONTHLY'), 'year' => env('STRIPE_PRICE_CREATOR_YEARLY')],
            'entitlements' => [
                'seats' => 5, 'brands' => 5, 'social_accounts' => 15, 'posts_per_month' => 400, 'monthly_ai_credits' => 10000,
                'active_workflows' => 5, 'analytics_history_days' => 90, 'client_workspaces' => 0, 'client_ai_credits' => 0, 'white_label' => false,
                'ad_accounts' => 1, 'active_ad_campaigns' => 5, 'ad_automation_rules' => 2, 'ad_ai_optimization' => false, 'ad_history_days' => 90,
            ],
        ],
        'pro' => [
            'name' => 'Pro', 'description' => 'For teams and growing businesses.', 'public' => true, 'placeholder' => true,
            'prices' => ['month' => 4900, 'year' => 49000], 'prices_bdt' => ['month' => 490000, 'year' => 4900000],
            'stripe_prices' => ['month' => env('STRIPE_PRICE_PRO_MONTHLY'), 'year' => env('STRIPE_PRICE_PRO_YEARLY')],
            'entitlements' => [
                'seats' => 15, 'brands' => 15, 'social_accounts' => 40, 'posts_per_month' => 2000, 'monthly_ai_credits' => 40000,
                'active_workflows' => 20, 'analytics_history_days' => 365, 'client_workspaces' => 0, 'client_ai_credits' => 0, 'white_label' => false,
                'ad_accounts' => 4, 'active_ad_campaigns' => 25, 'ad_automation_rules' => 15, 'ad_ai_optimization' => true, 'ad_history_days' => 365,
            ],
        ],
        'agency' => [
            'name' => 'Agency', 'description' => 'For agencies managing clients, with white-label branding.', 'public' => true, 'placeholder' => true,
            'prices' => ['month' => 14900, 'year' => 149000], 'prices_bdt' => ['month' => 1490000, 'year' => 14900000],
            'stripe_prices' => ['month' => env('STRIPE_PRICE_AGENCY_MONTHLY'), 'year' => env('STRIPE_PRICE_AGENCY_YEARLY')],
            'entitlements' => [
                'seats' => 30, 'brands' => 50, 'social_accounts' => 120, 'posts_per_month' => 10000, 'monthly_ai_credits' => 100000,
                'active_workflows' => 50, 'analytics_history_days' => 730, 'client_workspaces' => 10, 'client_ai_credits' => 100000, 'white_label' => true,
                'ad_accounts' => 15, 'active_ad_campaigns' => 100, 'ad_automation_rules' => 50, 'ad_ai_optimization' => true, 'ad_history_days' => 730,
            ],
            // The most an agency may give any one client workspace.
            'client_caps' => ['seats' => 10, 'brands' => 10, 'social_accounts' => 30, 'monthly_ai_credits' => 50000],
        ],
    ],

    // One-off credit purchases. Purchased credits don't expire and are used after the monthly allowance.
    'credit_packs' => [
        'credits-10k' => ['name' => '10,000 AI credits', 'credits' => 10000, 'price' => 1000, 'price_bdt' => 100000, 'placeholder' => true, 'stripe_price' => env('STRIPE_PRICE_CREDITS_10K')],
        'credits-50k' => ['name' => '50,000 AI credits', 'credits' => 50000, 'price' => 4500, 'price_bdt' => 450000, 'placeholder' => true, 'stripe_price' => env('STRIPE_PRICE_CREDITS_50K')],
    ],
];
