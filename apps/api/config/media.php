<?php

declare(strict_types=1);

// Media library limits (docs/SECURITY.md §6). Plan-based quotas replace the workspace default
// once billing entitlements exist (Stage 10).
return [
    'disk' => env('MEDIA_DISK', 'media'),
    'allowed_types' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
    'max_bytes' => (int) env('MEDIA_MAX_BYTES', 20 * 1024 * 1024),
    'max_pixels' => 40_000_000, // decompression-bomb guard
    'workspace_quota_bytes' => (int) env('MEDIA_WORKSPACE_QUOTA_BYTES', 5 * 1024 * 1024 * 1024),
    'upload_url_ttl_minutes' => 15,
    'download_url_ttl_minutes' => 10,
    'thumbnail_max_edge' => 480,
];
