<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

final readonly class ImageResult
{
    public function __construct(
        public string $bytes,
        public string $mimeType,
        public string $model,
    ) {}
}
