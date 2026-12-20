<?php

declare(strict_types=1);

namespace App\Modules\Brands\Domain;

/**
 * The brand profile document (BrandProfileData in the contract). Stored whole per version so a
 * version is a complete, self-contained snapshot.
 */
final class BrandProfile
{
    /** @return array<string, mixed> */
    public static function empty(): array
    {
        return self::normalize([]);
    }

    /**
     * Fills every section so stored documents always have the same shape, and records that facts
     * typed in by a person are confirmed by definition.
     *
     * @param  array<string, mixed>  $input  validated input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        $voice = is_array($input['voice'] ?? null) ? $input['voice'] : [];
        $colors = is_array($input['colors'] ?? null) ? $input['colors'] : [];
        $fonts = is_array($input['fonts'] ?? null) ? $input['fonts'] : [];
        $location = is_array($input['location'] ?? null) ? $input['location'] : [];

        return [
            'positioning' => (string) ($input['positioning'] ?? ''),
            'mission' => (string) ($input['mission'] ?? ''),
            'goals' => self::strings($input['goals'] ?? []),
            'audience_summary' => (string) ($input['audience_summary'] ?? ''),
            'colors' => [
                'primary' => isset($colors['primary']) && $colors['primary'] !== '' ? (string) $colors['primary'] : null,
                'secondary' => isset($colors['secondary']) && $colors['secondary'] !== '' ? (string) $colors['secondary'] : null,
                'accent' => isset($colors['accent']) && $colors['accent'] !== '' ? (string) $colors['accent'] : null,
            ],
            'fonts' => [
                'heading' => isset($fonts['heading']) && $fonts['heading'] !== '' ? (string) $fonts['heading'] : null,
                'body' => isset($fonts['body']) && $fonts['body'] !== '' ? (string) $fonts['body'] : null,
            ],
            'location' => [
                'country' => isset($location['country']) && $location['country'] !== '' ? (string) $location['country'] : null,
                'region' => isset($location['region']) && $location['region'] !== '' ? (string) $location['region'] : null,
                'city' => isset($location['city']) && $location['city'] !== '' ? (string) $location['city'] : null,
            ],
            'voice' => [
                'tone' => self::strings($voice['tone'] ?? []),
                'guidelines' => (string) ($voice['guidelines'] ?? ''),
                'preferred_terms' => self::strings($voice['preferred_terms'] ?? []),
                'avoided_terms' => self::strings($voice['avoided_terms'] ?? []),
                'example_phrases' => self::strings($voice['example_phrases'] ?? []),
            ],
            'audiences' => array_map(fn (array $a): array => [
                'name' => (string) $a['name'],
                'description' => (string) ($a['description'] ?? ''),
                'needs' => self::strings($a['needs'] ?? []),
            ], self::lists($input['audiences'] ?? [])),
            'content_pillars' => array_map(fn (array $p): array => [
                'name' => (string) $p['name'],
                'description' => (string) ($p['description'] ?? ''),
                'enabled' => (bool) ($p['enabled'] ?? true),
            ], self::lists($input['content_pillars'] ?? [])),
            'products' => array_map(fn (array $p): array => [
                'name' => (string) $p['name'],
                'description' => (string) ($p['description'] ?? ''),
                'url' => isset($p['url']) ? (string) $p['url'] : null,
                'claims' => array_map(function (array $c): array {
                    $source = (string) ($c['source'] ?? 'manual');

                    return [
                        'text' => (string) $c['text'],
                        'evidence' => isset($c['evidence']) ? (string) $c['evidence'] : null,
                        'source' => $source,
                        'source_url' => isset($c['source_url']) ? (string) $c['source_url'] : null,
                        'confirmed' => $source === 'manual' || (bool) ($c['confirmed'] ?? false),
                    ];
                }, self::lists($p['claims'] ?? [])),
            ], self::lists($input['products'] ?? [])),
            'rules' => array_map(fn (array $r): array => [
                'type' => (string) $r['type'],
                'text' => (string) $r['text'],
                'severity' => (string) $r['severity'],
            ], self::lists($input['rules'] ?? [])),
            'competitors' => array_map(fn (array $c): array => [
                'name' => (string) $c['name'],
                'url' => isset($c['url']) ? (string) $c['url'] : null,
                'notes' => (string) ($c['notes'] ?? ''),
            ], self::lists($input['competitors'] ?? [])),
        ];
    }

    /**
     * Facts taken from an external source (website, document, AI) that nobody has confirmed.
     *
     * @param  array<string, mixed>  $profile
     */
    public static function unconfirmedFacts(array $profile): int
    {
        $count = 0;
        foreach (self::lists($profile['products'] ?? []) as $product) {
            foreach (self::lists($product['claims'] ?? []) as $claim) {
                if (($claim['confirmed'] ?? false) !== true) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Stable hash of the document, recorded with each version for integrity checks.
     *
     * @param  array<string, mixed>  $profile
     */
    public static function checksum(array $profile): string
    {
        return hash('sha256', (string) json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_map(fn ($v) => (string) $v, $value)) : [];
    }

    /** @return list<array<string, mixed>> */
    private static function lists(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }
}
