<?php

declare(strict_types=1);

namespace App\Modules\Website\Hosting;

use App\Shared\Http\Errors\ApiException;

/** The hosting providers this deployment allows (config website.providers). */
final class Hosts
{
    public function __construct(private readonly NetlifyHosting $netlify, private readonly SimulatedHosting $simulated) {}

    public function get(?string $key): HostingProvider
    {
        $provider = match ($key) {
            'netlify' => $this->netlify,
            'simulated' => $this->simulated,
            default => null,
        };
        if ($provider === null || ! in_array($key, (array) config('website.providers'), true)) {
            throw new ApiException('website.hosting_unavailable', 'Connect hosting for this site first.', 409);
        }

        return $provider;
    }
}
