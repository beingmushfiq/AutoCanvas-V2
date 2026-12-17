<?php

declare(strict_types=1);

/*
 * Google Business Profile and reviews (LOCAL_PRESENCE_AND_REPUTATION.md). Fixture-only until
 * Google's third-party policy path is confirmed in writing (D-128): while the gate is unresolved,
 * no code path calls a Google API and only the fixture provider can be connected.
 */
return [
    // unresolved | cleared. "cleared" also needs an implemented, reviewed Google adapter.
    'policy_gate' => env('GBP_POLICY_GATE', 'unresolved'),
    'policy_checked_on' => '2026-12-12',

    // Google content may be kept at most 30 calendar days; it is refreshed on sync and purged after.
    'retention_days' => 30,

    // A location's data is "stale" after this long without a sync.
    'fresh_hours' => 168,

    // Google's limit for an owner reply.
    'reply_max_length' => 4096,

    'manage_url' => 'https://business.google.com/',

    /*
     * Capability keys (§7). "fixture" says whether the fixture provider offers it; nothing is
     * offered for Google while the policy gate is unresolved.
     */
    'capabilities' => [
        'gbp.accounts.read' => ['label' => 'Read accounts', 'fixture' => true],
        'gbp.locations.read' => ['label' => 'Read locations and profiles', 'fixture' => true],
        'gbp.locations.update' => ['label' => 'Update profile details', 'fixture' => true],
        'gbp.locations.media.manage' => ['label' => 'Manage photos', 'fixture' => false],
        'gbp.posts.create' => ['label' => 'Create posts', 'fixture' => false],
        'gbp.posts.update' => ['label' => 'Update posts', 'fixture' => false],
        'gbp.reviews.read' => ['label' => 'Read reviews', 'fixture' => true],
        'gbp.reviews.search' => ['label' => 'Search reviews across locations', 'fixture' => true],
        'gbp.reviews.summary.read' => ['label' => 'Review summaries', 'fixture' => true],
        'gbp.reviews.reply' => ['label' => 'Reply to reviews', 'fixture' => true],
        'gbp.reviews.reply.delete' => ['label' => 'Delete replies', 'fixture' => true],
        'gbp.notifications.subscribe' => ['label' => 'Review notifications', 'fixture' => false],
    ],
];
