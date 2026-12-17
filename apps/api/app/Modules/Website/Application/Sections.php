<?php

declare(strict_types=1);

namespace App\Modules\Website\Application;

use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Website\Domain\WebsiteForm;
use App\Shared\Http\Errors\ApiException;

/**
 * The constrained block model (WEBSITE_STUDIO.md §4): pages are lists of known section types
 * with plain-text fields, validated here and rendered only by trusted templates. No HTML, scripts
 * or arbitrary attributes are ever accepted from editors.
 */
final class Sections
{
    public const TYPES = ['hero', 'text', 'features', 'image', 'faq', 'cta', 'form'];

    public const FIELD_TYPES = ['text', 'email', 'tel', 'textarea', 'select', 'checkbox'];

    /**
     * Validates and normalizes a page's sections. Throws a 422 with per-field messages.
     *
     * @param  array<mixed>  $sections
     * @return list<array<string, mixed>>
     */
    public static function normalize(array $sections, string $workspaceId, string $projectId): array
    {
        $errors = [];
        $out = [];
        if (count($sections) > (int) config('website.limits.sections_per_page')) {
            $errors['sections'] = ['A page can have at most '.config('website.limits.sections_per_page').' sections.'];
        }
        foreach (array_values($sections) as $i => $raw) {
            $at = "sections.{$i}";
            if (! is_array($raw) || ! in_array($raw['type'] ?? null, self::TYPES, true)) {
                $errors[$at] = ['Choose a section type.'];

                continue;
            }
            $type = (string) $raw['type'];
            $s = ['type' => $type];
            $text = function (string $key, int $max, bool $required = false) use ($raw, $at, &$errors, &$s): void {
                $value = self::text($raw[$key] ?? '', $max + 1);
                if ($required && $value === '') {
                    $errors["{$at}.{$key}"] = ['This is required.'];
                } elseif (mb_strlen($value) > $max) {
                    $errors["{$at}.{$key}"] = ["Keep this under {$max} characters."];
                }
                $s[$key] = mb_substr($value, 0, $max);
            };
            $link = function (string $key, bool $required = false) use ($raw, $at, &$errors, &$s): void {
                $value = trim((string) (is_scalar($raw[$key] ?? null) ? $raw[$key] : ''));
                if ($value === '') {
                    if ($required) {
                        $errors["{$at}.{$key}"] = ['Add where the button goes.'];
                    }
                    $s[$key] = '';

                    return;
                }
                $normalized = self::link($value);
                if ($normalized === null) {
                    $errors["{$at}.{$key}"] = ['Use a page path like /contact, or a full https:// address, mailto: or tel: link.'];
                }
                $s[$key] = $normalized ?? '';
            };
            $items = function (array $fields, int $maxItems) use ($raw, $at, &$errors, &$s): void {
                $list = is_array($raw['items'] ?? null) ? array_values($raw['items']) : [];
                if ($list === [] || count($list) > $maxItems) {
                    $errors["{$at}.items"] = ["Add between 1 and {$maxItems} items."];
                }
                $s['items'] = [];
                foreach (array_slice($list, 0, $maxItems) as $j => $item) {
                    $row = [];
                    foreach ($fields as $key => [$max, $required]) {
                        $value = self::text(is_array($item) ? ($item[$key] ?? '') : '', $max + 1);
                        if ($required && $value === '') {
                            $errors["{$at}.items.{$j}.{$key}"] = ['This is required.'];
                        } elseif (mb_strlen($value) > $max) {
                            $errors["{$at}.items.{$j}.{$key}"] = ["Keep this under {$max} characters."];
                        }
                        $row[$key] = mb_substr($value, 0, $max);
                    }
                    $s['items'][] = $row;
                }
            };
            $image = function (bool $required) use ($raw, $at, $workspaceId, &$errors, &$s): void {
                $id = is_string($raw['image_id'] ?? null) ? $raw['image_id'] : null;
                if ($id === null || $id === '') {
                    if ($required) {
                        $errors["{$at}.image_id"] = ['Choose an image from the Content Library.'];
                    }
                    $s['image_id'] = null;

                    return;
                }
                $ok = MediaAsset::query()->where('workspace_id', $workspaceId)->where('origin', 'library')->whereKey($id)
                    ->where('declared_mime', 'like', 'image/%')->exists();
                if (! $ok) {
                    $errors["{$at}.image_id"] = ['Choose an image from this workspace\'s Content Library.'];
                }
                $s['image_id'] = $ok ? $id : null;
            };

            switch ($type) {
                case 'hero':
                    $text('heading', 120, true);
                    $text('subheading', 300);
                    $text('cta_label', 40);
                    $link('cta_href');
                    $image(false);
                    break;
                case 'text':
                    $text('heading', 120);
                    $text('body', 5000, true);
                    break;
                case 'features':
                    $text('heading', 120);
                    $items(['title' => [80, true], 'body' => [400, false]], 12);
                    break;
                case 'image':
                    $image(true);
                    $text('caption', 200);
                    break;
                case 'faq':
                    $text('heading', 120);
                    $items(['question' => [200, true], 'answer' => [1500, true]], 20);
                    break;
                case 'cta':
                    $text('heading', 120, true);
                    $text('body', 300);
                    $text('button_label', 40, true);
                    $link('button_href', true);
                    break;
                default: // form
                    $text('heading', 120);
                    $id = is_string($raw['form_id'] ?? null) ? $raw['form_id'] : '';
                    $ok = $id !== '' && WebsiteForm::query()->where('project_id', $projectId)->whereKey($id)->exists();
                    if (! $ok) {
                        $errors["{$at}.form_id"] = ['Choose one of this site\'s forms.'];
                    }
                    $s['form_id'] = $ok ? $id : null;
            }
            if (($s['cta_label'] ?? '') !== '' && ($s['cta_href'] ?? '') === '') {
                $errors["{$at}.cta_href"] = ['Add where the button goes.'];
            }
            $out[] = $s;
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'Some sections need fixing.', 422, ['fields' => $errors]);
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $seo
     * @return array{title: string, description: string, canonical: string, noindex: bool, og_image_id: string|null}
     */
    public static function seo(array $seo, string $workspaceId): array
    {
        $errors = [];
        $title = self::text($seo['title'] ?? '', 121);
        $description = self::text($seo['description'] ?? '', 301);
        $canonical = trim((string) (is_scalar($seo['canonical'] ?? null) ? $seo['canonical'] : ''));
        if (mb_strlen($title) > 120) {
            $errors['seo.title'] = ['Keep the search title under 120 characters.'];
        }
        if (mb_strlen($description) > 300) {
            $errors['seo.description'] = ['Keep the description under 300 characters.'];
        }
        if ($canonical !== '' && (self::link($canonical) === null || str_starts_with($canonical, 'mailto:') || str_starts_with($canonical, 'tel:') || str_starts_with($canonical, '#'))) {
            $errors['seo.canonical'] = ['Use a path like /about or a full https:// address.'];
        }
        $og = is_string($seo['og_image_id'] ?? null) && $seo['og_image_id'] !== '' ? $seo['og_image_id'] : null;
        if ($og !== null && ! MediaAsset::query()->where('workspace_id', $workspaceId)->where('origin', 'library')->whereKey($og)->exists()) {
            $errors['seo.og_image_id'] = ['Choose an image from this workspace\'s Content Library.'];
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'Some search settings need fixing.', 422, ['fields' => $errors]);
        }

        return ['title' => $title, 'description' => $description, 'canonical' => $canonical, 'noindex' => (bool) ($seo['noindex'] ?? false), 'og_image_id' => $og];
    }

    /**
     * @param  array<mixed>  $theme
     * @return array<string, string>
     */
    public static function theme(array $theme): array
    {
        $base = (array) config('website.default_theme');
        $out = [];
        $errors = [];
        foreach (['primary', 'accent', 'background', 'text'] as $key) {
            $value = strtoupper(trim((string) ($theme[$key] ?? $base[$key])));
            if (preg_match('/^#[0-9A-F]{6}$/', $value) !== 1) {
                $errors["theme.{$key}"] = ['Use a colour like #0F6E5C.'];
            }
            $out[$key] = $value;
        }
        $fonts = array_keys((array) config('website.fonts'));
        foreach (['font_heading', 'font_body'] as $key) {
            $value = (string) ($theme[$key] ?? $base[$key]);
            if (! in_array($value, $fonts, true)) {
                $errors["theme.{$key}"] = ['Choose one of the font styles.'];
            }
            $out[$key] = $value;
        }
        foreach (['radius' => ['none', 'small', 'large'], 'width' => ['narrow', 'normal', 'wide']] as $key => $allowed) {
            $value = (string) ($theme[$key] ?? $base[$key]);
            if (! in_array($value, $allowed, true)) {
                $errors["theme.{$key}"] = ['Choose one of the options.'];
            }
            $out[$key] = $value;
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'The theme has problems to fix.', 422, ['fields' => $errors]);
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $fields
     * @return list<array{key: string, label: string, type: string, required: bool, options?: list<string>}>
     */
    public static function formFields(array $fields): array
    {
        $errors = [];
        $out = [];
        $keys = [];
        if ($fields === [] || count($fields) > (int) config('website.limits.form_fields')) {
            $errors['fields'] = ['Add between 1 and '.config('website.limits.form_fields').' fields.'];
        }
        foreach (array_values($fields) as $i => $f) {
            $f = is_array($f) ? $f : [];
            $key = strtolower(trim((string) ($f['key'] ?? '')));
            $label = self::text($f['label'] ?? '', 121);
            $type = (string) ($f['type'] ?? '');
            if (preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) !== 1 || in_array($key, ['website', 'consent'], true) || in_array($key, $keys, true)) {
                $errors["fields.{$i}.key"] = ['Use a unique lowercase name like email or phone_number.'];
            }
            if ($label === '' || mb_strlen($label) > 120) {
                $errors["fields.{$i}.label"] = ['Add a label under 120 characters.'];
            }
            if (! in_array($type, self::FIELD_TYPES, true)) {
                $errors["fields.{$i}.type"] = ['Choose a field type.'];
            }
            $row = ['key' => $key, 'label' => mb_substr($label, 0, 120), 'type' => $type, 'required' => (bool) ($f['required'] ?? false)];
            if ($type === 'select') {
                $options = array_values(array_filter(array_map(fn ($o): string => self::text($o, 80), is_array($f['options'] ?? null) ? $f['options'] : []), fn (string $o): bool => $o !== ''));
                if ($options === [] || count($options) > 20) {
                    $errors["fields.{$i}.options"] = ['Add between 1 and 20 options.'];
                }
                $row['options'] = array_slice($options, 0, 20);
            }
            $keys[] = $key;
            $out[] = $row;
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'The form has problems to fix.', 422, ['fields' => $errors]);
        }

        return $out;
    }

    /** A safe link, or null: site paths, #anchors, http(s), mailto and tel only. */
    public static function link(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 500 || preg_match('/[\s<>"\'`\\\\]/', $value) === 1) {
            return null;
        }
        if (preg_match('#^/(?!/)[A-Za-z0-9\-._~/%?=&+\#]*$#', $value) === 1 || preg_match('/^#[A-Za-z0-9\-_]+$/', $value) === 1) {
            return $value;
        }
        if (preg_match('/^https?:\/\//i', $value) === 1) {
            $host = parse_url($value, PHP_URL_HOST);

            return filter_var($value, FILTER_VALIDATE_URL) !== false && is_string($host) && $host !== '' ? $value : null;
        }
        if (preg_match('/^mailto:[^@\s]+@[^@\s]+\.[A-Za-z]{2,}$/', $value) === 1 || preg_match('/^tel:\+?[0-9\-\s().]{3,30}$/', $value) === 1) {
            return $value;
        }

        return null;
    }

    /** A page path: "/" or lowercase kebab-case segments. */
    public static function isPath(string $path): bool
    {
        return $path === '/' || preg_match('#^(/[a-z0-9]+(?:-[a-z0-9]+)*){1,4}$#', $path) === 1;
    }

    /** Plain text with control characters removed, trimmed to at most $max characters. */
    public static function text(mixed $value, int $max): string
    {
        $text = is_scalar($value) ? (string) $value : '';
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);

        return mb_substr(trim(str_replace("\r\n", "\n", $text)), 0, $max);
    }

    /** WCAG contrast ratio between two #RRGGBB colours. */
    public static function contrast(string $a, string $b): float
    {
        $lum = function (string $hex): float {
            $c = array_map(fn (string $h): float => hexdec($h) / 255, str_split(ltrim($hex, '#'), 2));
            $c = array_map(fn (float $v): float => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);

            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        [$x, $y] = [$lum($a), $lum($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    /** Black or white, whichever reads better on the colour. */
    public static function onColour(string $hex): string
    {
        return self::contrast($hex, '#FFFFFF') >= self::contrast($hex, '#111111') ? '#FFFFFF' : '#111111';
    }
}
