<?php

declare(strict_types=1);

// Encryption for stored third-party secrets (OAuth tokens now; BYOK keys later). Production uses a
// managed KMS (docs/SECURITY.md §4); locally a dedicated key, separate from APP_KEY, is used.
return [
    'driver' => env('SECRETS_DRIVER', 'local'),
    // base64 32-byte key. If empty outside production it is derived from APP_KEY with a distinct label.
    'local_key' => env('APP_ENCRYPTION_KEY'),
    'local_key_version' => env('APP_ENCRYPTION_KEY_VERSION', 'local-v1'),
];
