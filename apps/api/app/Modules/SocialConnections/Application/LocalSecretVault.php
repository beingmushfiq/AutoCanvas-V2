<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Application;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * AES-256-GCM with a dedicated key (never APP_KEY itself). Stand-in for a KMS envelope vault in
 * local, CI and test environments; production must configure a managed key.
 */
final class LocalSecretVault implements SecretVault
{
    private readonly Encrypter $encrypter;

    public function __construct(?string $base64Key, private readonly string $version, string $appKey, bool $production)
    {
        if ($base64Key !== null && $base64Key !== '') {
            $key = base64_decode(str_starts_with($base64Key, 'base64:') ? substr($base64Key, 7) : $base64Key, true);
        } elseif (! $production) {
            // Distinct key material derived from APP_KEY, so the two keys are not interchangeable.
            $key = hash_hkdf('sha256', $appKey, 32, 'autocanvas-secret-vault-v1');
        } else {
            throw new RuntimeException('APP_ENCRYPTION_KEY (or a KMS driver) is required in production.');
        }
        if (! is_string($key) || strlen($key) !== 32) {
            throw new RuntimeException('APP_ENCRYPTION_KEY must be 32 bytes, base64-encoded.');
        }
        $this->encrypter = new Encrypter($key, 'aes-256-gcm');
    }

    public function encrypt(string $plaintext): string
    {
        return $this->version.':'.$this->encrypter->encryptString($plaintext);
    }

    public function decrypt(string $ciphertext): string
    {
        [$version, $payload] = explode(':', $ciphertext, 2) + [1 => ''];
        if ($version !== $this->version) {
            throw new RuntimeException("No key available for secret version [{$version}].");
        }

        return $this->encrypter->decryptString($payload);
    }

    public function keyVersion(): string
    {
        return $this->version;
    }
}
