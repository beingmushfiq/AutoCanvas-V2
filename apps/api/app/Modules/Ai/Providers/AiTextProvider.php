<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

/** The internal AI contract (AI_SYSTEM.md §2); features never call a vendor SDK directly. */
interface AiTextProvider
{
    public function key(): string;

    /** @throws ProviderError */
    public function generate(TextRequest $request, string $apiKey): TextResult;

    /** Checks a key with a cheap, read-only call. @throws ProviderError */
    public function testKey(string $apiKey): void;
}
