<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

final readonly class TextRequest
{
    public function __construct(
        public string $model,
        public string $system,
        public string $user,
        public int $maxOutputTokens,
    ) {}
}
