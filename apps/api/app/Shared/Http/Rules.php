<?php

declare(strict_types=1);

namespace App\Shared\Http;

use Illuminate\Validation\Rules\Password;

/** Shared validation rules so every endpoint validates the same fields the same way. */
final class Rules
{
    /** Interface locales (D-015). Bangla is accepted now; its translations ship before launch. */
    public const LOCALES = ['en', 'bn'];

    /** @return list<mixed> */
    public static function password(): array
    {
        // Length over composition (NIST SP 800-63B); no external breach-check call.
        return ['required', 'string', Password::min(12)->max(128), 'confirmed'];
    }

    /** @return list<string> */
    public static function timezone(): array
    {
        return ['string', 'timezone:all'];
    }

    /** @return list<string> */
    public static function locale(): array
    {
        return ['string', 'in:'.implode(',', self::LOCALES)];
    }

    /** @return list<string> */
    public static function currency(): array
    {
        return ['string', 'regex:/^[A-Za-z]{3}$/'];
    }
}
