<?php

declare(strict_types=1);

namespace App\Modules\Feed\Application;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Carbon;
use Throwable;

/** Parses RSS 2.0 and Atom safely; finds a feed link in HTML pages. */
final class FeedParser
{
    private const MAX_ENTRIES = 100;

    public function isXml(string $body): bool
    {
        return preg_match('/^\s*(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*<(rss|feed|rdf:RDF)\b/is', $body) === 1;
    }

    /** Returns null when the document isn't a feed this parser understands. */
    public function parse(string $body): ?ParsedFeed
    {
        // No DTDs: blocks external entities and entity-expansion ("billion laughs") attacks.
        if (stripos($body, '<!DOCTYPE') !== false || stripos($body, '<!ENTITY') !== false) {
            return null;
        }
        $doc = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $ok = $doc->loadXML($body, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (! $ok || $doc->documentElement === null) {
            return null;
        }
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('a', 'http://www.w3.org/2005/Atom');
        $xp->registerNamespace('dc', 'http://purl.org/dc/elements/1.1/');
        $xp->registerNamespace('content', 'http://purl.org/rss/1.0/modules/content/');

        return match ($doc->documentElement->localName) {
            'rss' => $this->rss($xp),
            'feed' => $this->atom($xp),
            default => null,
        };
    }

    /** Finds `<link rel="alternate" type="application/rss+xml">` in an HTML page. */
    public function discoverFeedUrl(string $html, string $pageUrl): ?string
    {
        if (preg_match_all('#<link\b[^>]*>#i', $html, $links) === 0) {
            return null;
        }
        foreach ($links[0] as $tag) {
            if (preg_match('#rel=["\']?alternate#i', $tag) === 1
                && preg_match('#type=["\']?application/(rss|atom)\+xml#i', $tag) === 1
                && preg_match('#href=["\']([^"\']+)["\']#i', $tag, $href) === 1) {
                return $this->absolute(html_entity_decode($href[1]), $pageUrl);
            }
        }

        return null;
    }

    private function rss(DOMXPath $xp): ParsedFeed
    {
        $channelLanguage = $this->text($xp, '/rss/channel/language');
        $entries = [];
        foreach ($xp->query('/rss/channel/item') ?: [] as $i => $item) {
            if ($i >= self::MAX_ENTRIES || ! $item instanceof DOMElement) {
                break;
            }
            $link = Text::url($this->text($xp, 'link', $item));
            $guid = $this->text($xp, 'guid', $item);
            $title = Text::plain($this->text($xp, 'title', $item), 300);
            $html = $this->text($xp, 'content:encoded', $item) ?? $this->text($xp, 'description', $item);
            $categories = $this->values($xp, 'category', $item);
            $enclosure = $this->text($xp, 'enclosure/@type', $item) ?? '';
            $text = Text::plain($html);
            $externalId = $guid ?? $link ?? sha1(($title ?? '').($text ?? ''));
            $entries[] = new FeedEntry(
                externalId: mb_substr($externalId, 0, 500),
                url: $link ?? Text::url($guid),
                title: $title,
                text: $text,
                author: Text::plain($this->text($xp, 'dc:creator', $item) ?? $this->text($xp, 'author', $item), 200),
                publishedAt: $this->date($this->text($xp, 'pubDate', $item) ?? $this->text($xp, 'dc:date', $item)),
                topics: Text::topics($categories, $text),
                format: $this->format($enclosure),
                language: $this->language($channelLanguage),
                fieldsCollected: array_keys(array_filter(['title' => $title !== null, 'summary' => $text !== null, 'link' => $link !== null, 'categories' => $categories !== []])),
            );
        }

        return new ParsedFeed(
            Text::plain($this->text($xp, '/rss/channel/title'), 300) ?? 'Untitled feed',
            Text::url($this->text($xp, '/rss/channel/link')),
            $entries,
        );
    }

    private function atom(DOMXPath $xp): ParsedFeed
    {
        $root = $xp->document->documentElement;
        $feedLanguage = $root?->getAttribute('xml:lang') ?: null;
        $entries = [];
        foreach ($xp->query('/a:feed/a:entry') ?: [] as $i => $entry) {
            if ($i >= self::MAX_ENTRIES || ! $entry instanceof DOMElement) {
                break;
            }
            $link = Text::url($this->text($xp, 'a:link[not(@rel) or @rel="alternate"]/@href', $entry));
            $title = Text::plain($this->text($xp, 'a:title', $entry), 300);
            $text = Text::plain($this->text($xp, 'a:summary', $entry) ?? $this->text($xp, 'a:content', $entry));
            $categories = $this->values($xp, 'a:category/@term', $entry);
            $entries[] = new FeedEntry(
                externalId: mb_substr($this->text($xp, 'a:id', $entry) ?? $link ?? sha1(($title ?? '').($text ?? '')), 0, 500),
                url: $link,
                title: $title,
                text: $text,
                author: Text::plain($this->text($xp, 'a:author/a:name', $entry), 200),
                publishedAt: $this->date($this->text($xp, 'a:published', $entry) ?? $this->text($xp, 'a:updated', $entry)),
                topics: Text::topics($categories, $text),
                format: 'article',
                language: $this->language($entry->getAttribute('xml:lang') ?: $feedLanguage),
                fieldsCollected: array_keys(array_filter(['title' => $title !== null, 'summary' => $text !== null, 'link' => $link !== null, 'categories' => $categories !== []])),
            );
        }

        return new ParsedFeed(
            Text::plain($this->text($xp, '/a:feed/a:title'), 300) ?? 'Untitled feed',
            Text::url($this->text($xp, '/a:feed/a:link[not(@rel) or @rel="alternate"]/@href')),
            $entries,
        );
    }

    private function text(DOMXPath $xp, string $path, ?DOMElement $context = null): ?string
    {
        $list = $xp->query($path, $context);
        $node = $list === false ? null : $list->item(0);
        $value = $node instanceof \DOMNode ? trim($node->textContent) : '';

        return $value === '' ? null : $value;
    }

    /** @return list<string> */
    private function values(DOMXPath $xp, string $path, DOMElement $context): array
    {
        $out = [];
        foreach ($xp->query($path, $context) ?: [] as $node) {
            if ($node instanceof \DOMNode && trim($node->textContent) !== '') {
                $out[] = trim($node->textContent);
            }
        }

        return $out;
    }

    private function date(?string $value): ?Carbon
    {
        if ($value === null) {
            return null;
        }
        try {
            return Carbon::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function language(?string $value): ?string
    {
        $value = strtolower(trim((string) $value));

        return preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $value) === 1 ? $value : null;
    }

    private function format(string $enclosureType): string
    {
        return match (true) {
            str_starts_with($enclosureType, 'video/') => 'video',
            str_starts_with($enclosureType, 'image/') => 'image',
            default => 'article',
        };
    }

    private function absolute(string $href, string $base): ?string
    {
        if (preg_match('#^https?://#i', $href) === 1) {
            return Text::url($href);
        }
        $b = parse_url($base);
        $origin = ($b['scheme'] ?? 'https').'://'.($b['host'] ?? '');
        if (str_starts_with($href, '//')) {
            return Text::url(($b['scheme'] ?? 'https').':'.$href);
        }

        return Text::url(str_starts_with($href, '/') ? $origin.$href : $origin.'/'.$href);
    }
}
