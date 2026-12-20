<?php

declare(strict_types=1);

/*
 * Cross-service orchestration (SERVICE_INTEGRATION_MATRIX.md, E18). Provider costs are recorded
 * for visibility only: nothing here charges a customer (D-168).
 */
return [
    /*
     * Estimated provider prices in micro-units of the currency, per unit. PLACEHOLDERS until
     * checked against each provider's current rate card for the customer's market.
     */
    'costs' => [
        'currency' => 'USD',
        'placeholder' => true,
        'checked_on' => null,
        'whatsapp' => [
            // Business-initiated template messages are charged per delivered message by category.
            'marketing' => 25_000,
            'utility' => 4_000,
            'authentication' => 4_000,
            'service' => 0,
        ],
        'ai' => [
            // Placeholder unit estimate per completed managed generation/image; never charged directly here.
            'text_generation' => 5_000,
            'image_generation' => 40_000,
        ],
        'website' => [
            // Placeholder hosting deploy estimate per non-simulated release.
            'release_deploy' => 10_000,
        ],
    ],

    // Periods offered for cross-service metrics, in days.
    'metric_periods' => [7, 30, 90],
];
