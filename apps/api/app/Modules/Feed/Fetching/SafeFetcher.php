<?php

declare(strict_types=1);

namespace App\Modules\Feed\Fetching;

use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\UriInterface;
use Throwable;

/**
 * Fetches user-supplied URLs without letting them reach internal systems (INTEGRATIONS.md §7):
 * http(s) on ports 80/443 only, every resolved address must be public, the connection is pinned
 * to the checked address (no DNS rebinding), each redirect is re-checked, and size, type and
 * time are limited.
 */
final class SafeFetcher
{
    private const MAX_REDIRECTS = 3;

    public function __construct(private readonly HostResolver $resolver) {}

    /** Checks a URL without fetching it. Returns the normalized URL. */
    public function check(string $url): string
    {
        $this->target($url);

        return $url;
    }

    /**
     * @param  list<string>  $types  allowed content types (prefix match)
     * @param  array<string, string>  $headers
     */
    public function get(string $url, array $types, int $maxBytes, array $headers = []): FetchResult
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $port, $ip] = $this->target($url);
            try {
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    // Connect only to the address that was checked (no DNS rebinding).
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:".(str_contains($ip, ':') ? "[{$ip}]" : $ip)]],
                    // Abort mid-transfer once the size limit is passed.
                    'progress' => function (int $total, int $downloaded) use ($maxBytes): void {
                        if ($total > $maxBytes || $downloaded > $maxBytes) {
                            throw new UnsafeFetch('too_large', 'The response is too large to read.');
                        }
                    },
                ])->connectTimeout(5)->timeout(10)
                    ->withHeaders(['User-Agent' => 'AutoCanvasFeedReader/1.0', 'Accept' => implode(', ', $types).', */*;q=0.1'] + $headers)
                    ->get($url);
            } catch (Throwable $e) {
                // Guzzle wraps exceptions thrown from the progress callback.
                for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
                    if ($cause instanceof UnsafeFetch) {
                        throw $cause;
                    }
                }
                if ($e instanceof ConnectionException || $e instanceof TransferException) {
                    throw new UnsafeFetch('unreachable', 'The site could not be reached. Check the address and try again later.');
                }
                throw $e;
            }

            $status = $response->status();
            if ($status >= 300 && $status < 400 && $status !== 304) {
                $location = $response->header('Location');
                if ($location === '') {
                    throw new UnsafeFetch('bad_redirect', 'The site redirected without saying where to.');
                }
                $url = $this->resolveRelative($response->effectiveUri(), $url, $location);

                continue;
            }
            if ($status === 304) {
                return new FetchResult($url, 304, '', '', null, null);
            }
            if ($status >= 400) {
                throw new UnsafeFetch('http_'.$status, "The site answered with an error ({$status}).");
            }

            $type = strtolower(trim(explode(';', $response->header('Content-Type'))[0]));
            if ($type !== '' && ! array_any($types, fn (string $t): bool => str_starts_with($type, $t))) {
                throw new UnsafeFetch('wrong_type', 'This address doesn\'t return a feed or web page.');
            }

            $body = $response->body();
            if (strlen($body) > $maxBytes) {
                throw new UnsafeFetch('too_large', 'The response is too large to read.');
            }

            return new FetchResult($url, $status, $type, $body, $response->header('ETag') ?: null, $response->header('Last-Modified') ?: null);
        }

        throw new UnsafeFetch('too_many_redirects', 'The site redirected too many times.');
    }

    /** @return array{0: string, 1: int, 2: string} host, port and the checked IP to connect to */
    private function target(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new UnsafeFetch('invalid_url', 'Enter a full web address starting with https:// or http://.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeFetch('invalid_url', 'Addresses with a username or password aren\'t supported.');
        }
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($port, [80, 443], true)) {
            throw new UnsafeFetch('blocked_port', 'Only the standard web ports (80 and 443) are supported.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolver->resolve($host);
        if ($ips === []) {
            throw new UnsafeFetch('not_found', 'That site could not be found.');
        }
        foreach ($ips as $ip) {
            if (! IpPolicy::isPublic($ip)) {
                throw new UnsafeFetch('blocked_address', 'That address points to a private or internal network, which AutoCanvas can\'t read.');
            }
        }

        return [$host, $port, $ips[0]];
    }

    private function resolveRelative(?UriInterface $effective, string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }
        $b = parse_url((string) ($effective ?? $base));
        $origin = ($b['scheme'] ?? 'https').'://'.($b['host'] ?? '').(isset($b['port']) ? ':'.$b['port'] : '');
        if (str_starts_with($location, '//')) {
            return ($b['scheme'] ?? 'https').':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');

        return $origin.$dir.$location;
    }
}
