<?php

declare(strict_types=1);

namespace App\Modules\Website\Application;

use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Ugc\Application\UgcRights;
use App\Modules\Website\Domain\WebsiteForm;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Domain\WebsiteRedirect;

/**
 * The SEO, accessibility and safety review before release (WEBSITE_STUDIO.md §8): errors block a
 * release, warnings are shown and recorded with it.
 */
final class Inspector
{
    public function __construct(private readonly UgcRights $rights) {}

    /**
     * @param  list<array{page_id: string, path: string, title: string, sections: list<array<string, mixed>>, seo: array<string, mixed>}>  $pages
     * @return list<array{severity: string, code: string, message: string, page_id: string|null}>
     */
    public function inspect(WebsiteProject $project, array $pages, bool $release): array
    {
        $f = [];
        $add = function (string $severity, string $code, string $message, ?string $pageId = null) use (&$f): void {
            $f[] = ['severity' => $severity, 'code' => $code, 'message' => $message, 'page_id' => $pageId];
        };
        $paths = array_column($pages, 'path');
        $redirects = WebsiteRedirect::query()->where('project_id', $project->id)->get();
        $redirectFrom = $redirects->pluck('from_path')->all();

        if ($pages === []) {
            $add('error', $release ? 'nothing_approved' : 'no_pages', $release ? 'No pages are approved yet. Approve at least the home page.' : 'Add a home page to start.');
        } elseif (! in_array('/', $paths, true)) {
            $add('error', 'home_missing', $release ? 'The home page (/) isn\'t approved.' : 'Add a home page with the path /.');
        }

        // Theme contrast (WCAG 2.2 AA for normal text).
        $t = $project->theme;
        if (Sections::contrast($t['text'], $t['background']) < 4.5) {
            $add('error', 'contrast_text', 'Text and background colours don\'t contrast enough to read (WCAG AA needs 4.5:1).');
        }
        if (Sections::contrast($t['primary'], Sections::onColour($t['primary'])) < 4.5) {
            $add('error', 'contrast_button', 'Button text can\'t be read on the main colour. Choose a darker or lighter main colour.');
        }
        if (Sections::contrast($t['primary'], $t['background']) < 4.5) {
            $add('warning', 'contrast_links', 'Links in the main colour are hard to read on the background.');
        }

        $titles = [];
        $descriptions = [];
        $formIds = WebsiteForm::query()->where('project_id', $project->id)->where('status', 'active')->pluck('id')->all();
        foreach ($pages as $p) {
            $id = $p['page_id'];
            $name = "\"{$p['title']}\"";
            $seoTitle = trim((string) ($p['seo']['title'] ?? '')) !== '' ? (string) $p['seo']['title'] : $p['title'];
            $titles[mb_strtolower($seoTitle)][] = $p['title'];
            $description = trim((string) ($p['seo']['description'] ?? ''));
            if ($description === '') {
                $add('warning', 'description_missing', "{$name} has no search description.", $id);
            } else {
                $descriptions[mb_strtolower($description)][] = $p['title'];
                if (mb_strlen($description) > 160) {
                    $add('warning', 'description_long', "{$name}'s search description is over 160 characters and may be cut off.", $id);
                }
            }
            if (mb_strlen($seoTitle) > 60) {
                $add('warning', 'title_long', "{$name}'s search title is over 60 characters and may be cut off.", $id);
            }
            if ($p['seo']['noindex'] ?? false) {
                $add('info', 'noindex', "{$name} is hidden from search engines and left out of the sitemap.", $id);
            }
            if ($p['sections'] === []) {
                $add('warning', 'empty_page', "{$name} has no sections.", $id);
            }
            $text = '';
            $media = [];
            foreach ($p['sections'] as $s) {
                array_walk_recursive($s, function (mixed $v) use (&$text): void {
                    $text .= is_string($v) ? ' '.$v : '';
                });
                if (is_string($s['image_id'] ?? null)) {
                    $media[] = $s['image_id'];
                }
                if ($s['type'] === 'form' && ! in_array($s['form_id'] ?? null, $formIds, true)) {
                    $add('error', 'form_missing', "{$name} uses a form that was deleted or closed.", $id);
                }
                foreach ($this->links($s) as $href) {
                    if (str_starts_with($href, '/')) {
                        $path = rtrim((string) strtok($href, '?#'), '/') ?: '/';
                        if (! in_array($path, $paths, true) && ! in_array($path, $redirectFrom, true)) {
                            $add('error', 'broken_link', "{$name} links to {$path}, which ".($release ? 'isn\'t an approved page' : 'isn\'t a page').' or redirect.', $id);
                        }
                    }
                }
            }
            if (is_string($p['seo']['og_image_id'] ?? null)) {
                $media[] = $p['seo']['og_image_id'];
            } elseif ($p['path'] === '/' && ! ($p['seo']['noindex'] ?? false)) {
                $add('warning', 'og_image_missing', "{$name} has no social share image (og:image). Add one for richer link previews.", $id);
            }
            if (array_filter($p['sections'], fn (array $s): bool => ($s['type'] ?? null) === 'faq') !== []) {
                $add('info', 'aeo_faq_ready', "{$name} includes an FAQ section — FAQPage JSON-LD schema will be emitted automatically for search and AI engines.", $id);
            }
            if (stripos($text, '[to confirm]') !== false) {
                $add('error', 'unconfirmed', "{$name} still has [to confirm] placeholders. Replace them with checked facts.", $id);
            }
            foreach (array_unique($media) as $assetId) {
                $this->checkMedia($add, $assetId, $p, $text);
            }
        }
        foreach ($titles as $list) {
            if (count($list) > 1) {
                $add('warning', 'duplicate_title', 'These pages share a search title: '.implode(', ', $list).'.');
            }
        }
        foreach ($descriptions as $list) {
            if (count($list) > 1) {
                $add('warning', 'duplicate_description', 'These pages share a search description: '.implode(', ', $list).'.');
            }
        }

        // Redirects: shadowed by pages, loops and chains between site paths.
        $map = $redirects->filter(fn (WebsiteRedirect $r): bool => str_starts_with($r->to, '/'))->mapWithKeys(fn (WebsiteRedirect $r): array => [$r->from_path => rtrim((string) strtok($r->to, '?#'), '/') ?: '/'])->all();
        foreach ($redirects as $r) {
            if (in_array($r->from_path, $paths, true)) {
                $add('warning', 'redirect_shadowed', "The redirect from {$r->from_path} never runs: a page exists at that path.");
            }
            $seen = [$r->from_path];
            $next = $map[$r->from_path] ?? null;
            while ($next !== null && isset($map[$next])) {
                if (in_array($next, $seen, true)) {
                    $add('error', 'redirect_loop', "Redirects starting at {$r->from_path} go round in a loop.");
                    break;
                }
                $seen[] = $next;
                $next = $map[$next];
            }
            if ($next !== null && count($seen) > 1 && ! in_array($next, $seen, true)) {
                $add('warning', 'redirect_chain', "The redirect from {$r->from_path} goes through other redirects; point it straight to {$next}.");
            }
        }

        $order = ['error' => 0, 'warning' => 1, 'info' => 2];
        usort($f, fn (array $a, array $b): int => $order[$a['severity']] <=> $order[$b['severity']]);

        return $f;
    }

    /** @param array{page_id: string, title: string} $page */
    private function checkMedia(callable $add, string $assetId, array $page, string $text): void
    {
        $asset = MediaAsset::query()->find($assetId);
        $name = "\"{$page['title']}\"";
        if ($asset === null || $asset->origin !== 'library') {
            $add('error', 'image_missing', "{$name} uses an image that was deleted from the Content Library.", $page['page_id']);

            return;
        }
        if ($asset->status !== MediaAsset::READY) {
            $add('error', 'image_not_ready', "\"{$asset->filename}\" on {$name} hasn't finished processing.", $page['page_id']);
        }
        if (trim((string) $asset->alt_text) === '') {
            $add('error', 'image_alt_missing', "\"{$asset->filename}\" on {$name} has no alt text. Add it in the Content Library.", $page['page_id']);
        }
        if ($asset->rights_status === 'unknown') {
            $add('error', 'image_rights_unknown', "Confirm usage rights for \"{$asset->filename}\" in the Content Library.", $page['page_id']);
        }
        foreach ($this->rights->issuesFor($asset, 'website', $text, now()) as $issue) {
            $add($issue['severity'], $issue['code'], $issue['message'], $page['page_id']);
        }
    }

    /**
     * @param  array<string, mixed>  $s
     * @return list<string>
     */
    private function links(array $s): array
    {
        $links = array_values(array_filter([(string) ($s['cta_href'] ?? ''), (string) ($s['button_href'] ?? '')]));
        if ($s['type'] === 'text' && preg_match_all('/\[[^\]\n]{1,200}\]\(([^)\s]{1,500})\)/', (string) $s['body'], $m) > 0) {
            foreach ($m[1] as $href) {
                if (Sections::link($href) !== null) {
                    $links[] = $href;
                }
            }
        }

        return $links;
    }
}
