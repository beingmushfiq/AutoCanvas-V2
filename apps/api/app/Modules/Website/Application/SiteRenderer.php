<?php

declare(strict_types=1);

namespace App\Modules\Website\Application;

use App\Modules\Website\Domain\WebsiteForm;

/**
 * Renders validated sections to static, script-free HTML with trusted templates
 * (WEBSITE_STUDIO.md §4, §7). Every editor-supplied string is escaped; links pass Sections::link;
 * each page carries a Content Security Policy that forbids scripts and limits form targets.
 *
 * @phpstan-type Site array{site_name: string, locale: string, theme: array<string, string>, base_path: string, base_url: string|null, form_action: string, preview: bool, nav: list<array{path: string, title: string}>, media: array<string, array{src: string, alt: string, width: int|null, height: int|null}>, forms: array<string, WebsiteForm>}
 * @phpstan-type Page array{path: string, title: string, sections: list<array<string, mixed>>, seo: array<string, mixed>, updated_at?: string, author_name?: string|null, is_article?: bool}
 */
final class SiteRenderer
{
    private const JSON = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    /**
     * @param  Site  $site
     * @param  Page  $page
     */
    public function page(array $site, array $page): string
    {
        $e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $seo = $page['seo'];
        $title = trim((string) ($seo['title'] ?? '')) !== '' ? (string) $seo['title'] : $page['title'].' | '.$site['site_name'];
        $description = (string) ($seo['description'] ?? '');
        $head = ['<meta charset="utf-8">', '<meta name="viewport" content="width=device-width, initial-scale=1">', '<meta http-equiv="Content-Security-Policy" content="'.$e($this->csp($site)).'">', '<title>'.$e($title).'</title>'];
        if ($description !== '') {
            $head[] = '<meta name="description" content="'.$e($description).'">';
        }
        $canonical = $this->canonical($site, $page);
        if ($canonical !== null) {
            $head[] = '<link rel="canonical" href="'.$e($canonical).'">';
            $head[] = '<meta property="og:url" content="'.$e($canonical).'">';
        }
        if ($seo['noindex'] ?? false) {
            $head[] = '<meta name="robots" content="noindex">';
        }
        $isArticle = ($page['is_article'] ?? false) === true;
        $head[] = '<meta property="og:type" content="'.($isArticle ? 'article' : 'website').'">';
        $head[] = '<meta property="og:site_name" content="'.$e($site['site_name']).'">';
        $head[] = '<meta property="og:locale" content="'.$e(str_replace('-', '_', $site['locale'])).'">';
        $head[] = '<meta property="og:title" content="'.$e($title).'">';
        if ($description !== '') {
            $head[] = '<meta property="og:description" content="'.$e($description).'">';
        }
        $og = is_string($seo['og_image_id'] ?? null) ? ($site['media'][$seo['og_image_id']] ?? null) : null;
        $ogUrl = $og !== null && $site['base_url'] !== null && ! $site['preview']
            ? rtrim($site['base_url'], '/').'/assets/media/'.basename($og['src'])
            : null;
        if ($ogUrl !== null) {
            $head[] = '<meta property="og:image" content="'.$e($ogUrl).'">';
            if (trim($og['alt']) !== '') {
                $head[] = '<meta property="og:image:alt" content="'.$e($og['alt']).'">';
            }
        }
        $head[] = '<meta name="twitter:card" content="'.($ogUrl !== null ? 'summary_large_image' : 'summary').'">';
        $head[] = '<meta name="twitter:title" content="'.$e($title).'">';
        if ($description !== '') {
            $head[] = '<meta name="twitter:description" content="'.$e($description).'">';
        }
        if ($ogUrl !== null) {
            $head[] = '<meta name="twitter:image" content="'.$e($ogUrl).'">';
            if (trim($og['alt']) !== '') {
                $head[] = '<meta name="twitter:image:alt" content="'.$e($og['alt']).'">';
            }
        }
        $head[] = $site['preview'] ? '<style>'.$this->css($site['theme']).'</style>' : '<link rel="stylesheet" href="'.$e($site['base_path'].'/assets/site.css').'">';
        foreach ($this->structuredData($site, $page, $canonical) as $data) {
            $head[] = '<script type="application/ld+json">'.json_encode($data, self::JSON).'</script>';
        }

        $hasH1 = ($page['sections'][0]['type'] ?? null) === 'hero';
        $main = $hasH1 ? '' : '<div class="wrap"><h1 class="page-title">'.$e($page['title']).'</h1></div>';
        foreach ($page['sections'] as $i => $section) {
            $main .= $this->section($site, $section, $i === 0 && $hasH1, $i);
        }

        return "<!DOCTYPE html>\n<html lang=\"".$e($site['locale']).'"><head>'.implode('', $head).'</head><body>'
            .'<a class="skip" href="#main">Skip to content</a>'.$this->header($site, $page['path'])
            .'<main id="main">'.$main.'</main>'.$this->footer($site).'</body></html>';
    }

    /** @param Site $site */
    public function notFound(array $site): string
    {
        return $this->page($site, ['path' => '/404', 'title' => 'Page not found', 'seo' => ['noindex' => true], 'sections' => [
            ['type' => 'text', 'heading' => '', 'body' => 'Sorry, this page doesn\'t exist. [Go to the home page](/)'],
        ]]);
    }

    /** @param array<string, string> $theme */
    public function css(array $theme): string
    {
        $fonts = (array) config('website.fonts');
        $radius = ['none' => '0', 'small' => '6px', 'large' => '16px'][$theme['radius']] ?? '6px';
        $width = ['narrow' => '44rem', 'normal' => '64rem', 'wide' => '76rem'][$theme['width']] ?? '64rem';
        $on = Sections::onColour($theme['primary']);
        $muted = $theme['text'].'B3';

        return <<<CSS
:root{--primary:{$theme['primary']};--accent:{$theme['accent']};--bg:{$theme['background']};--text:{$theme['text']};--muted:{$muted};--on-primary:{$on};--radius:{$radius};--width:{$width}}
*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}
body{margin:0;background:var(--bg);color:var(--text);font-family:{$fonts[$theme['font_body']]};font-size:1.0625rem;line-height:1.6}
h1,h2,h3,summary{font-family:{$fonts[$theme['font_heading']]};line-height:1.2;margin:0 0 .5em}
h1{font-size:clamp(2rem,5vw,3rem)}h2{font-size:clamp(1.5rem,3.5vw,2rem)}h3{font-size:1.2rem}
a{color:var(--primary)}a:focus-visible,button:focus-visible,input:focus-visible,textarea:focus-visible,select:focus-visible,summary:focus-visible{outline:3px solid var(--accent);outline-offset:2px}
img{max-width:100%;height:auto;border-radius:var(--radius)}
.skip{position:absolute;left:-999px}.skip:focus{left:1rem;top:1rem;background:var(--bg);padding:.5rem;z-index:10}
.wrap,section{max-width:var(--width);margin:0 auto;padding:2.5rem 1.25rem}
header{border-bottom:1px solid #8883}header .wrap{display:flex;flex-wrap:wrap;gap:1rem;align-items:center;justify-content:space-between;padding:1rem 1.25rem}
.brand{font-weight:700;text-decoration:none;color:var(--text);font-size:1.15rem}
nav ul{display:flex;flex-wrap:wrap;gap:1rem;list-style:none;margin:0;padding:0}nav a{text-decoration:none}nav a[aria-current=page]{font-weight:700;text-decoration:underline}
.hero{display:grid;gap:2rem;align-items:center;padding-top:4rem;padding-bottom:4rem}.hero.with-image{grid-template-columns:repeat(auto-fit,minmax(18rem,1fr))}
.lead{font-size:1.25rem;color:var(--muted)}
.button{display:inline-block;background:var(--primary);color:var(--on-primary);padding:.75rem 1.25rem;border-radius:var(--radius);text-decoration:none;font-weight:600;border:0;font:inherit;cursor:pointer}
.grid{display:grid;gap:1.25rem;grid-template-columns:repeat(auto-fit,minmax(15rem,1fr))}.grid article{padding:1.25rem;border:1px solid #8884;border-radius:var(--radius)}
.cta{text-align:center}.cta .inner{background:var(--primary);color:var(--on-primary);padding:2.5rem 1.25rem;border-radius:var(--radius)}.cta .button{background:var(--bg);color:var(--text)}
details{border-bottom:1px solid #8884;padding:1rem 0}summary{cursor:pointer;font-weight:600;margin:0}
figure{margin:0}figcaption{color:var(--muted);font-size:.9rem;margin-top:.5rem}
form{display:grid;gap:1rem;max-width:36rem}label{display:grid;gap:.35rem;font-weight:600}.check{display:flex;gap:.5rem;align-items:flex-start;font-weight:400}
input,textarea,select{font:inherit;padding:.6rem;border:1px solid #8889;border-radius:var(--radius);background:var(--bg);color:var(--text)}
.hp{position:absolute;left:-9999px}
footer{border-top:1px solid #8883;color:var(--muted);font-size:.9rem}
CSS;
    }

    /**
     * @param  array{base_url: string|null}  $site
     * @param  list<array{path: string, seo: array<string, mixed>, updated_at?: string}>  $pages
     */
    public function sitemap(array $site, array $pages): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($pages as $p) {
            if (($p['seo']['noindex'] ?? false) || $site['base_url'] === null) {
                continue;
            }
            $loc = htmlspecialchars(rtrim($site['base_url'], '/').($p['path'] === '/' ? '/' : $p['path']), ENT_XML1);
            $xml .= "  <url><loc>{$loc}</loc>".(isset($p['updated_at']) ? '<lastmod>'.substr($p['updated_at'], 0, 10).'</lastmod>' : '')."</url>\n";
        }

        return $xml.'</urlset>'."\n";
    }

    /** @param array{base_url: string|null} $site */
    public function robots(array $site): string
    {
        $sitemapLine = $site['base_url'] !== null ? 'Sitemap: '.rtrim($site['base_url'], '/')."/sitemap.xml\n" : '';

        return "User-agent: *\nAllow: /\n\n"
            ."User-agent: GPTBot\nAllow: /\n\n"
            ."User-agent: OAI-SearchBot\nAllow: /\n\n"
            ."User-agent: ClaudeBot\nAllow: /\n\n"
            ."User-agent: PerplexityBot\nAllow: /\n\n"
            .$sitemapLine;
    }

    /**
     * Generates an llmstxt.org-compliant markdown index for AI search & answer engines (GEO/AEO).
     *
     * @param  array{site_name: string, base_url: string|null}  $site
     * @param  list<array{path: string, title: string, sections: list<array<string, mixed>>, seo: array<string, mixed>}>  $pages
     * @param  list<array{title: string, path: string, summary: string}>  $entries
     */
    public function llmsTxt(array $site, array $pages, array $entries = []): string
    {
        $base = $site['base_url'] !== null ? rtrim($site['base_url'], '/') : '';
        $lines = ["# {$site['site_name']}", ''];
        $home = collect($pages)->firstWhere('path', '/');
        $homeDesc = trim((string) ($home['seo']['description'] ?? ''));
        if ($homeDesc !== '') {
            $lines[] = "> {$homeDesc}";
            $lines[] = '';
        }

        $lines[] = '## Pages';
        foreach ($pages as $p) {
            if ($p['seo']['noindex'] ?? false) {
                continue;
            }
            $url = $base.($p['path'] === '/' ? '/' : $p['path']);
            $desc = trim((string) ($p['seo']['description'] ?? ''));
            $lines[] = "- [{$p['title']}]({$url})".($desc !== '' ? ": {$desc}" : '');
        }

        if ($entries !== []) {
            $lines[] = '';
            $lines[] = '## Articles & Resources';
            foreach ($entries as $entry) {
                $url = $base.$entry['path'];
                $summary = trim($entry['summary']);
                $lines[] = "- [{$entry['title']}]({$url})".($summary !== '' ? ": {$summary}" : '');
            }
        }

        $faqItems = [];
        foreach ($pages as $p) {
            if ($p['seo']['noindex'] ?? false) {
                continue;
            }
            foreach ($p['sections'] as $s) {
                if (($s['type'] ?? null) === 'faq' && is_array($s['items'] ?? null)) {
                    foreach ($s['items'] as $item) {
                        $faqItems[] = $item;
                    }
                }
            }
        }
        if ($faqItems !== []) {
            $lines[] = '';
            $lines[] = '## Frequently Asked Questions';
            foreach ($faqItems as $item) {
                $lines[] = "### {$item['question']}";
                $lines[] = (string) $item['answer'];
                $lines[] = '';
            }
        }

        if ($base !== '') {
            $lines[] = '';
            $lines[] = "Sitemap: {$base}/sitemap.xml";
        }

        return implode("\n", $lines)."\n";
    }

    /** @param list<array{from: string, to: string, status: int}> $redirects Netlify's _redirects format */
    public function redirects(array $redirects): string
    {
        return implode('', array_map(fn (array $r): string => "{$r['from']} {$r['to']} {$r['status']}\n", $redirects));
    }

    // --- Pieces ---

    /** @param Site $site */
    private function csp(array $site): string
    {
        if ($site['preview']) {
            return "default-src 'none'; img-src https: http: data: blob:; style-src 'unsafe-inline'; form-action 'none'; base-uri 'none'";
        }
        $action = parse_url($site['form_action']);
        $origin = ($action['scheme'] ?? 'https').'://'.($action['host'] ?? '').(isset($action['port']) ? ':'.$action['port'] : '');

        return "default-src 'none'; img-src 'self' data:; style-src 'self'; form-action {$origin}; base-uri 'none'";
    }

    /**
     * @param  Site  $site
     * @param  Page  $page
     */
    private function canonical(array $site, array $page): ?string
    {
        $custom = (string) ($page['seo']['canonical'] ?? '');
        if ($custom !== '') {
            return str_starts_with($custom, '/') ? ($site['base_url'] !== null ? rtrim($site['base_url'], '/').$custom : null) : $custom;
        }

        return $site['base_url'] !== null ? rtrim($site['base_url'], '/').($page['path'] === '/' ? '/' : $page['path']) : null;
    }

    /**
     * @param  Site  $site
     * @param  Page  $page
     * @return list<array<string, mixed>>
     */
    private function structuredData(array $site, array $page, ?string $canonical): array
    {
        $out = [];
        if ($page['path'] === '/' && $site['base_url'] !== null) {
            $out[] = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $site['site_name'], 'url' => rtrim($site['base_url'], '/').'/'];
        }
        if ($page['path'] !== '/' && $page['path'] !== '/404' && $site['base_url'] !== null && $canonical !== null) {
            $out[] = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => $site['site_name'], 'item' => rtrim($site['base_url'], '/').'/'],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $page['title'], 'item' => $canonical],
                ],
            ];
        }
        if (($page['is_article'] ?? false) === true) {
            $article = [
                '@context' => 'https://schema.org',
                '@type' => 'BlogPosting',
                'headline' => $page['title'],
                'publisher' => ['@type' => 'Organization', 'name' => $site['site_name']],
            ];
            $desc = trim((string) ($page['seo']['description'] ?? ''));
            if ($desc !== '') {
                $article['description'] = $desc;
            }
            if ($canonical !== null) {
                $article['url'] = $canonical;
            }
            if (is_string($page['author_name'] ?? null) && trim($page['author_name']) !== '') {
                $article['author'] = ['@type' => 'Person', 'name' => trim($page['author_name'])];
            }
            if (is_string($page['updated_at'] ?? null) && $page['updated_at'] !== '') {
                $article['dateModified'] = $page['updated_at'];
            }
            $out[] = $article;
        }
        $questions = [];
        foreach ($page['sections'] as $s) {
            if ($s['type'] === 'faq') {
                foreach ($s['items'] as $item) {
                    $questions[] = ['@type' => 'Question', 'name' => $item['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['answer']]];
                }
            }
        }
        if ($questions !== []) {
            $out[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $questions] + ($canonical !== null ? ['url' => $canonical] : []);
        }

        return $out;
    }

    /** @param Site $site */
    private function header(array $site, string $current): string
    {
        $e = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $items = '';
        foreach ($site['nav'] as $n) {
            $items .= '<li><a href="'.$e($this->href($site, $n['path'])).'"'.($n['path'] === $current ? ' aria-current="page"' : '').'>'.$e($n['title']).'</a></li>';
        }

        return '<header><div class="wrap"><a class="brand" href="'.$e($this->href($site, '/')).'">'.$e($site['site_name']).'</a>'
            .($items !== '' ? '<nav aria-label="Main"><ul>'.$items.'</ul></nav>' : '').'</div></header>';
    }

    /** @param Site $site */
    private function footer(array $site): string
    {
        return '<footer><div class="wrap">© '.date('Y').' '.htmlspecialchars($site['site_name'], ENT_QUOTES | ENT_HTML5, 'UTF-8').'</div></footer>';
    }

    /**
     * @param  Site  $site
     * @param  array<string, mixed>  $s
     */
    private function section(array $site, array $s, bool $h1, int $index): string
    {
        $e = fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $h = fn (string $text, string $tag = 'h2'): string => $text !== '' ? "<{$tag}>".$e($text)."</{$tag}>" : '';
        $id = 'section-'.($index + 1);

        switch ($s['type']) {
            case 'hero':
                $img = $this->img($site, $s['image_id'] ?? null);

                return '<section class="hero'.($img !== '' ? ' with-image' : '').'" id="'.$id.'"><div>'.$h((string) $s['heading'], $h1 ? 'h1' : 'h2')
                    .(($s['subheading'] ?? '') !== '' ? '<p class="lead">'.$e($s['subheading']).'</p>' : '')
                    .(($s['cta_label'] ?? '') !== '' ? '<p><a class="button" href="'.$e($this->href($site, (string) $s['cta_href'])).'">'.$e($s['cta_label']).'</a></p>' : '')
                    .'</div>'.$img.'</section>';
            case 'text':
                return '<section class="text" id="'.$id.'">'.$h((string) $s['heading']).$this->rich($site, (string) $s['body']).'</section>';
            case 'features':
                $items = implode('', array_map(fn (array $i): string => '<article>'.$h($i['title'], 'h3').($i['body'] !== '' ? '<p>'.$e($i['body']).'</p>' : '').'</article>', $s['items']));

                return '<section class="features" id="'.$id.'">'.$h((string) $s['heading']).'<div class="grid">'.$items.'</div></section>';
            case 'image':
                return '<section class="image" id="'.$id.'"><figure>'.$this->img($site, $s['image_id'] ?? null).(($s['caption'] ?? '') !== '' ? '<figcaption>'.$e($s['caption']).'</figcaption>' : '').'</figure></section>';
            case 'faq':
                $items = implode('', array_map(fn (array $i): string => '<details><summary>'.$e($i['question']).'</summary><p>'.$e($i['answer']).'</p></details>', $s['items']));

                return '<section class="faq" id="'.$id.'">'.$h((string) $s['heading']).$items.'</section>';
            case 'cta':
                return '<section class="cta" id="'.$id.'"><div class="inner">'.$h((string) $s['heading']).(($s['body'] ?? '') !== '' ? '<p>'.$e($s['body']).'</p>' : '')
                    .'<p><a class="button" href="'.$e($this->href($site, (string) $s['button_href'])).'">'.$e($s['button_label']).'</a></p></div></section>';
            default:
                $form = $site['forms'][(string) ($s['form_id'] ?? '')] ?? null;

                return '<section class="form" id="'.$id.'">'.$h((string) ($s['heading'] ?? '')).($form !== null ? $this->form($site, $form) : '').'</section>';
        }
    }

    /** @param Site $site */
    private function form(array $site, WebsiteForm $form): string
    {
        $e = fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $p = 'f'.substr(str_replace('-', '', $form->id), 0, 8);
        $html = '<form method="post" action="'.$e(rtrim($site['form_action'], '/').'/website-forms/'.$form->id.'/submissions').'">';
        foreach ($form->fields as $f) {
            $id = "{$p}-{$f['key']}";
            $req = $f['required'] ? ' required' : '';
            $label = $e($f['label']).($f['required'] ? '' : ' <span>(optional)</span>');
            $html .= match ($f['type']) {
                'textarea' => '<label for="'.$id.'">'.$label.'<textarea id="'.$id.'" name="'.$f['key'].'" rows="5" maxlength="5000"'.$req.'></textarea></label>',
                'select' => '<label for="'.$id.'">'.$label.'<select id="'.$id.'" name="'.$f['key'].'"'.$req.'><option value="">Choose…</option>'
                    .implode('', array_map(fn (string $o): string => '<option>'.$e($o).'</option>', $f['options'] ?? [])).'</select></label>',
                'checkbox' => '<label class="check" for="'.$id.'"><input type="checkbox" id="'.$id.'" name="'.$f['key'].'" value="yes"'.$req.'>'.$label.'</label>',
                default => '<label for="'.$id.'">'.$label.'<input type="'.$f['type'].'" id="'.$id.'" name="'.$f['key'].'" maxlength="500"'
                    .($f['type'] === 'email' ? ' autocomplete="email"' : ($f['type'] === 'tel' ? ' autocomplete="tel"' : '')).$req.'></label>',
            };
        }
        if ($form->consent_text !== null && $form->consent_text !== '') {
            $html .= '<label class="check" for="'.$p.'-consent"><input type="checkbox" id="'.$p.'-consent" name="consent" value="yes" required>'.$e($form->consent_text).'</label>';
        }

        // A field people can't see: bots that fill it are dropped.
        return $html.'<div class="hp" aria-hidden="true"><label>Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label></div>'
            .'<p><button class="button" type="submit">Send</button></p></form>';
    }

    /** @param Site $site */
    private function img(array $site, mixed $id): string
    {
        $m = is_string($id) ? ($site['media'][$id] ?? null) : null;
        if ($m === null) {
            return '';
        }
        $e = fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return '<img src="'.$e($m['src']).'" alt="'.$e($m['alt']).'"'.($m['width'] ? ' width="'.$m['width'].'"' : '').($m['height'] ? ' height="'.$m['height'].'"' : '').' loading="lazy">';
    }

    /** @param Site $site */
    private function href(array $site, string $href): string
    {
        return str_starts_with($href, '/') ? $site['base_path'].($href === '/' && $site['base_path'] !== '' ? '/' : $href) : $href;
    }

    /** @param Site $site */
    private function rich(array $site, string $text): string
    {
        $out = '';
        foreach (preg_split('/\n\s*\n/', $text) ?: [] as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn (string $l): bool => $l !== ''));
            if ($lines === []) {
                continue;
            }
            $isList = array_filter($lines, fn (string $l): bool => ! str_starts_with($l, '- ')) === [];
            $out .= $isList
                ? '<ul>'.implode('', array_map(fn (string $l): string => '<li>'.$this->inline($site, substr($l, 2)).'</li>', $lines)).'</ul>'
                : '<p>'.implode('<br>', array_map(fn (string $l): string => $this->inline($site, $l), $lines)).'</p>';
        }

        return $out;
    }

    /** @param Site $site */
    private function inline(array $site, string $text): string
    {
        $e = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $out = '';
        $pos = 0;
        preg_match_all('/\[([^\]\n]{1,200})\]\(([^)\s]{1,500})\)|\*\*([^*\n]{1,500})\*\*/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $m) {
            $out .= $e(substr($text, $pos, $m[0][1] - $pos));
            $bold = $m[3] ?? null;
            if ($bold !== null && $bold[1] >= 0) {
                $out .= '<strong>'.$e($bold[0]).'</strong>';
            } else {
                $label = (string) ($m[1][0] ?? '');
                $href = Sections::link((string) ($m[2][0] ?? ''));
                $out .= $href !== null ? '<a href="'.$e($this->href($site, $href)).'">'.$e($label).'</a>' : $e($label);
            }
            $pos = $m[0][1] + strlen($m[0][0]);
        }

        return $out.$e(substr($text, $pos));
    }
}
