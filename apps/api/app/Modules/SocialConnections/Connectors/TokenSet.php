<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Connectors;

use Carbon\CarbonImmutable;

/** Tokens returned by a provider. Lives only in memory until encrypted by the vault. */
final class TokenSet
{
    /** @param list<string> $scopes */
    public function __construct(
        public readonly string $accessToken,
        public readonly ?string $refreshToken,
        public readonly ?CarbonImmutable $expiresAt,
        public readonly array $scopes,
        public readonly string $subjectId,
        public readonly string $subjectName,
    ) {}

    /** Never let tokens reach logs or dumps. */
    public function __debugInfo(): array
    {
        return ['subjectId' => $this->subjectId, 'scopes' => $this->scopes, 'expiresAt' => $this->expiresAt?->toIso8601String()];
    }
}
