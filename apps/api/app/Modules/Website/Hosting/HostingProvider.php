<?php

declare(strict_types=1);

namespace App\Modules\Website\Hosting;

use App\Modules\Website\Domain\WebsiteDomain;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Domain\WebsiteRelease;

/**
 * A provider-neutral deployment target (WEBSITE_STUDIO.md §4). Releases are immutable zip
 * archives built by AutoCanvas; providers only host them. Failures throw HostingFailure.
 */
interface HostingProvider
{
    public function key(): string;

    /**
     * Checks the credentials and creates or links the site.
     *
     * @return array{site_id: string, staging_url: string}
     */
    public function connect(WebsiteProject $project, ?string $token, ?string $siteId): array;

    /** The path the site is served under on its host: "" at the root. */
    public function basePath(WebsiteProject $project): string;

    /** @return array{deploy_id: string, state: string, url: string|null} state is ready or processing */
    public function deploy(WebsiteProject $project, WebsiteRelease $release, string $zip): array;

    /** @return array{state: string, url: string|null, error: string|null} state is ready, processing or error */
    public function status(WebsiteProject $project, WebsiteRelease $release): array;

    /** Makes an earlier release live again. */
    public function restore(WebsiteProject $project, WebsiteRelease $release): void;

    public function attachDomain(WebsiteProject $project, WebsiteDomain $domain): void;

    public function detachDomain(WebsiteProject $project, WebsiteDomain $domain): void;

    /** none | pending | issued | failed */
    public function sslStatus(WebsiteProject $project, WebsiteDomain $domain): string;
}
