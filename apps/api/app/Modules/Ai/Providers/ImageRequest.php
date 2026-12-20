<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

final readonly class ImageRequest
{
    public function __construct(
        public string $model,
        public string $prompt,
        public string $size,
    ) {}
}
