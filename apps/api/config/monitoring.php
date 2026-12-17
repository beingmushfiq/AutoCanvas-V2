<?php

declare(strict_types=1);

/*
 * Operational monitoring (DEVELOPMENT_PLAN Stage 12). The metrics endpoint is opt-in: it stays
 * disabled (404) until a token is configured, so nothing operational is exposed by default.
 */
return [
    // Bearer token the metrics endpoint requires. Empty disables the endpoint entirely.
    'metrics_token' => (string) env('METRICS_TOKEN', ''),

    // The scheduler writes this cache key each minute; readiness and metrics read it to tell
    // whether cron is still firing. A run older than the staleness window counts as stopped.
    'scheduler_heartbeat_key' => 'monitoring:scheduler:last_run_at',
    'scheduler_stale_after_seconds' => (int) env('MONITORING_SCHEDULER_STALE_SECONDS', 180),
];
