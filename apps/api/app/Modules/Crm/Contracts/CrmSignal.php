<?php

declare(strict_types=1);

namespace App\Modules\Crm\Contracts;

/**
 * Inbound lead or engagement signal from any AutoCanvas module (WhatsApp, website form, inbox,
 * or Track 3 paid ad lead form). Always treated as untrusted plain data.
 */
final readonly class CrmSignal
{
    /** @param array<string, mixed>|null $attribution */
    public function __construct(
        public string $workspaceId,
        public string $channel,
        public string $externalId,
        public string $fullName,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $brandId = null,
        public ?string $source = null,
        public ?string $summary = null,
        public ?array $attribution = null,
    ) {}
}
