<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

final readonly class TextResult
{
    public function __construct(
        public string $text,
        public int $inputTokens,
        public int $outputTokens,
        public string $model,
        public bool $truncated = false,
    ) {}
}
