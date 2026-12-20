<?php

declare(strict_types=1);

/*
 * AI providers and price metadata (AI_SYSTEM.md §2, BILLING.md §4).
 * Prices are configuration with a source and verification date, never hard-coded in features.
 * A provider without a configured model and price can't be used with managed credits;
 * it still works with a workspace's own key (BYOK), which is metered but not charged.
 */
return [
    'providers' => [
        'simulated' => [
            'name' => 'Simulated AI',
            'enabled' => (bool) env('AI_SIMULATED_ENABLED', env('APP_ENV') !== 'production'),
            'model' => 'simulated-text-v1',
            'managed_key' => 'simulated',
            'price' => [
                'input_usd_per_mtok' => 1.0,
                'output_usd_per_mtok' => 5.0,
                'source' => 'AutoCanvas simulation; not a real provider price',
                'verified_at' => '2026-12-14',
            ],
        ],
        'anthropic' => [
            'name' => 'Anthropic Claude',
            'enabled' => true,
            'model' => env('AI_ANTHROPIC_MODEL', 'claude-opus-5-5'),
            'managed_key' => env('ANTHROPIC_API_KEY'),
            'price' => [
                'input_usd_per_mtok' => (float) env('AI_ANTHROPIC_INPUT_USD_PER_MTOK', 4.0),
                'output_usd_per_mtok' => (float) env('AI_ANTHROPIC_OUTPUT_USD_PER_MTOK', 20.0),
                'source' => 'Anthropic API pricing for claude-opus-5-5',
                'verified_at' => env('AI_ANTHROPIC_PRICE_VERIFIED_AT', '2026-11-03'),
            ],
        ],
        'openai' => [
            'name' => 'OpenAI',
            'enabled' => true,
            'model' => env('AI_OPENAI_MODEL'),
            'managed_key' => env('OPENAI_API_KEY'),
            'price' => [
                'input_usd_per_mtok' => env('AI_OPENAI_INPUT_USD_PER_MTOK'),
                'output_usd_per_mtok' => env('AI_OPENAI_OUTPUT_USD_PER_MTOK'),
                'source' => 'OpenAI API pricing',
                'verified_at' => env('AI_OPENAI_PRICE_VERIFIED_AT'),
            ],
        ],
        'gemini' => [
            'name' => 'Google Gemini',
            'enabled' => true,
            'model' => env('AI_GEMINI_MODEL'),
            'managed_key' => env('GEMINI_API_KEY'),
            'price' => [
                'input_usd_per_mtok' => env('AI_GEMINI_INPUT_USD_PER_MTOK'),
                'output_usd_per_mtok' => env('AI_GEMINI_OUTPUT_USD_PER_MTOK'),
                'source' => 'Google Gemini API pricing',
                'verified_at' => env('AI_GEMINI_PRICE_VERIFIED_AT'),
            ],
        ],
    ],

    // Prices older than this need re-verifying before managed use.
    'price_max_age_days' => (int) env('AI_PRICE_MAX_AGE_DAYS', 120),

    // Output cap per request; reservations are sized from it.
    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 4000),
    'request_timeout_seconds' => (int) env('AI_REQUEST_TIMEOUT', 90),

    // Image generation providers (E08-08). Prices are verified configuration in USD micro-dollars per image.
    'image_providers' => [
        'simulated' => [
            'name' => 'Simulated AI Image',
            'enabled' => (bool) env('AI_SIMULATED_ENABLED', env('APP_ENV') !== 'production'),
            'model' => 'simulated-image-v1',
            'managed_key' => 'simulated',
            'sizes' => ['1024x1024', '1024x1536', '1536x1024'],
            'price' => [
                'usd_per_image_micros' => 40000,
                'source' => 'AutoCanvas simulation; not a real provider price',
                'verified_at' => '2026-12-20',
            ],
        ],
        'openai' => [
            'name' => 'OpenAI Images',
            'enabled' => true,
            'model' => env('AI_OPENAI_IMAGE_MODEL'),
            'managed_key' => env('OPENAI_API_KEY'),
            'sizes' => ['1024x1024', '1024x1536', '1536x1024'],
            'price' => [
                'usd_per_image_micros' => env('AI_OPENAI_IMAGE_USD_MICROS'),
                'source' => 'OpenAI Images API pricing',
                'verified_at' => env('AI_OPENAI_IMAGE_PRICE_VERIFIED_AT'),
            ],
        ],
    ],
];
