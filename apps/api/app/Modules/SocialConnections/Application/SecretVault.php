<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Application;

/**
 * Encrypts third-party secrets at rest. Ciphertext records the key version so keys can rotate
 * (create new version -> re-encrypt -> retire old, docs/DEPLOYMENT.md §5).
 */
interface SecretVault
{
    public function encrypt(string $plaintext): string;

    public function decrypt(string $ciphertext): string;

    public function keyVersion(): string;
}
