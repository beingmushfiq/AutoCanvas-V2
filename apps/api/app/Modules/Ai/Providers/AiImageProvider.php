<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

/**
 * Provider-neutral image generation adapter (AI_SYSTEM.md §2, E08-08).
 * Returned bytes are untrusted: callers must sniff MIME type and verify dimensions before storing.
 */
interface AiImageProvider
{
    public function key(): string;

    /** @throws ProviderError */
    public function generate(ImageRequest $request, string $apiKey): ImageResult;
}
