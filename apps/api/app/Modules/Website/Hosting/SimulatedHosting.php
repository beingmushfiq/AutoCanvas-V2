<?php

declare(strict_types=1);

namespace App\Modules\Website\Hosting;

use App\Modules\Website\Domain\WebsiteDomain;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Domain\WebsiteRelease;

/**
 * Serves releases from AutoCanvas itself at /hosted/<slug> (D-148): for local use, demos and
 * tests. Releases are already stored; "deploying" only moves the live pointer.
 */
final class SimulatedHosting implements HostingProvider
{
    public function key(): string
    {
        return 'simulated';
    }

    public function connect(WebsiteProject $project, ?string $token, ?string $siteId): array
    {
        return ['site_id' => 'simulated-'.$project->slug, 'staging_url' => rtrim((string) config('website.public_api_url'), '/').'/hosted/'.$project->slug];
    }

    public function basePath(WebsiteProject $project): string
    {
        return rtrim((string) parse_url((string) config('website.public_api_url'), PHP_URL_PATH), '/').'/hosted/'.$project->slug;
    }

    public function deploy(WebsiteProject $project, WebsiteRelease $release, string $zip): array
    {
        return ['deploy_id' => 'simulated-'.$release->number, 'state' => 'ready', 'url' => $project->staging_url];
    }

    public function status(WebsiteProject $project, WebsiteRelease $release): array
    {
        return ['state' => 'ready', 'url' => $project->staging_url, 'error' => null];
    }

    public function restore(WebsiteProject $project, WebsiteRelease $release): void {}

    public function attachDomain(WebsiteProject $project, WebsiteDomain $domain): void {}

    public function detachDomain(WebsiteProject $project, WebsiteDomain $domain): void {}

    public function sslStatus(WebsiteProject $project, WebsiteDomain $domain): string
    {
        return 'issued';
    }
}
