<?php

declare(strict_types=1);

use App\Modules\Feed\Fetching\IpPolicy;
use App\Modules\Feed\Fetching\SafeFetcher;
use App\Modules\Feed\Fetching\UnsafeFetch;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Http::preventStrayRequests());

function fetchOutcome(string $url): string
{
    try {
        app(SafeFetcher::class)->get($url, ['application/rss+xml', 'text/xml'], 1000);

        return 'fetched';
    } catch (UnsafeFetch $e) {
        return $e->reason;
    }
}

it('treats only public unicast addresses as fetchable', function (string $ip, bool $public): void {
    expect(IpPolicy::isPublic($ip))->toBe($public);
})->with([
    ['93.184.215.14', true], ['2606:4700::1111', true],
    ['127.0.0.1', false], ['10.1.2.3', false], ['172.20.0.1', false], ['192.168.1.1', false],
    ['169.254.169.254', false], ['100.64.0.1', false], ['0.0.0.0', false], ['224.0.0.1', false],
    ['::1', false], ['fd00::1', false], ['fe80::1', false], ['::ffff:127.0.0.1', false], ['64:ff9b::a00:1', false],
    ['not-an-ip', false],
]);

it('refuses hosts that resolve to private or metadata addresses', function (array $ips): void {
    fakeDns(['internal.example.com' => $ips]);
    expect(fetchOutcome('https://internal.example.com/feed'))->toBe('blocked_address');
})->with([[['10.0.0.5']], [['169.254.169.254']], [['93.184.215.14', '127.0.0.1']]]);

it('refuses unsupported schemes, ports and credentials', function (string $url, string $reason): void {
    fakeDns();
    expect(fetchOutcome($url))->toBe($reason);
})->with([
    ['file:///etc/passwd', 'invalid_url'], ['gopher://example.com/', 'invalid_url'], ['ftp://example.com/feed', 'invalid_url'],
    ['https://example.com:8443/feed', 'blocked_port'], ['http://127.0.0.1/feed', 'blocked_address'],
    ['http://[::1]/feed', 'blocked_address'], ['https://user:pw@example.com/feed', 'invalid_url'],
]);

it('re-checks every redirect, so a public URL can\'t bounce to an internal one', function (): void {
    fakeDns(['public.example.com' => ['93.184.215.14'], 'metadata.example.com' => ['169.254.169.254']]);
    Http::fake(['public.example.com/*' => Http::response('', 302, ['Location' => 'http://metadata.example.com/latest/meta-data'])]);

    expect(fetchOutcome('https://public.example.com/feed'))->toBe('blocked_address');
    Http::assertSentCount(1);
});

it('limits redirects, size and content type', function (): void {
    fakeDns();
    Http::fake([
        'loop.example.com/*' => Http::response('', 301, ['Location' => '/again']),
        'big.example.com/*' => Http::response(str_repeat('x', 5000), 200, ['Content-Type' => 'text/xml']),
        'binary.example.com/*' => Http::response('MZ', 200, ['Content-Type' => 'application/octet-stream']),
    ]);

    expect(fetchOutcome('https://loop.example.com/feed'))->toBe('too_many_redirects')
        ->and(fetchOutcome('https://big.example.com/feed'))->toBe('too_large')
        ->and(fetchOutcome('https://binary.example.com/feed'))->toBe('wrong_type');
});
