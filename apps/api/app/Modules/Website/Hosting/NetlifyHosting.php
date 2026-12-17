<?php

declare(strict_types=1);

namespace App\Modules\Website\Hosting;

use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\Website\Domain\WebsiteDomain;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Domain\WebsiteRelease;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Netlify (D-148): each release is uploaded as a zip deploy; rollback restores an earlier deploy;
 * custom domains and certificates are managed on the Netlify site.
 */
final class NetlifyHosting implements HostingProvider
{
    public function __construct(private readonly SecretVault $vault) {}

    public function key(): string
    {
        return 'netlify';
    }

    public function connect(WebsiteProject $project, ?string $token, ?string $siteId): array
    {
        if ($token === null || trim($token) === '') {
            throw new HostingFailure('token_missing', 'Add a Netlify personal access token.');
        }
        $site = $siteId !== null && $siteId !== ''
            ? $this->json($this->client($token)->get('sites/'.rawurlencode($siteId)))
            : $this->json($this->client($token)->post('sites', ['name' => 'autocanvas-'.$project->slug]));

        return ['site_id' => (string) ($site['id'] ?? ''), 'staging_url' => (string) ($site['ssl_url'] ?? $site['url'] ?? '')];
    }

    public function basePath(WebsiteProject $project): string
    {
        return '';
    }

    public function deploy(WebsiteProject $project, WebsiteRelease $release, string $zip): array
    {
        $deploy = $this->json($this->client($this->token($project))->withBody($zip, 'application/zip')->timeout(120)
            ->post('sites/'.rawurlencode((string) $project->hosting_site_id).'/deploys'));

        return [
            'deploy_id' => (string) ($deploy['id'] ?? ''),
            'state' => ($deploy['state'] ?? '') === 'ready' ? 'ready' : 'processing',
            'url' => isset($deploy['deploy_ssl_url']) ? (string) $deploy['deploy_ssl_url'] : null,
        ];
    }

    public function status(WebsiteProject $project, WebsiteRelease $release): array
    {
        $deploy = $this->json($this->client($this->token($project))->get('deploys/'.rawurlencode((string) $release->provider_deploy_id)));
        $state = (string) ($deploy['state'] ?? '');

        return [
            'state' => match ($state) {
                'ready' => 'ready', 'error', 'rejected' => 'error', default => 'processing'
            },
            'url' => isset($deploy['deploy_ssl_url']) ? (string) $deploy['deploy_ssl_url'] : null,
            'error' => isset($deploy['error_message']) ? mb_substr((string) $deploy['error_message'], 0, 250) : null,
        ];
    }

    public function restore(WebsiteProject $project, WebsiteRelease $release): void
    {
        $this->json($this->client($this->token($project))
            ->post('sites/'.rawurlencode((string) $project->hosting_site_id).'/deploys/'.rawurlencode((string) $release->provider_deploy_id).'/restore'));
    }

    public function attachDomain(WebsiteProject $project, WebsiteDomain $domain): void
    {
        $client = $this->client($this->token($project));
        $path = 'sites/'.rawurlencode((string) $project->hosting_site_id);
        $site = $this->json($client->get($path));
        $aliases = array_values(array_filter((array) ($site['domain_aliases'] ?? []), 'is_string'));
        $body = $domain->is_primary || ($site['custom_domain'] ?? null) === null
            ? ['custom_domain' => $domain->hostname]
            : ['domain_aliases' => array_values(array_unique([...$aliases, $domain->hostname]))];
        $this->json($client->patch($path, $body));
        // Certificates are issued once DNS points at Netlify; a failure here is retried by the health check.
        try {
            $client->post("{$path}/ssl");
        } catch (ConnectionException) {
        }
    }

    public function detachDomain(WebsiteProject $project, WebsiteDomain $domain): void
    {
        $client = $this->client($this->token($project));
        $path = 'sites/'.rawurlencode((string) $project->hosting_site_id);
        $site = $this->json($client->get($path));
        $body = ['domain_aliases' => array_values(array_filter((array) ($site['domain_aliases'] ?? []), fn ($a): bool => $a !== $domain->hostname))];
        if (($site['custom_domain'] ?? null) === $domain->hostname) {
            $body['custom_domain'] = null;
        }
        $this->json($client->patch($path, $body));
    }

    public function sslStatus(WebsiteProject $project, WebsiteDomain $domain): string
    {
        $site = $this->json($this->client($this->token($project))->get('sites/'.rawurlencode((string) $project->hosting_site_id)));
        $domains = [$site['custom_domain'] ?? null, ...(array) ($site['domain_aliases'] ?? [])];
        if (! in_array($domain->hostname, $domains, true)) {
            return 'none';
        }

        return ($site['ssl'] ?? false) === true ? 'issued' : 'pending';
    }

    private function token(WebsiteProject $project): string
    {
        if ($project->encrypted_hosting_token === null) {
            throw new HostingFailure('token_missing', 'Reconnect Netlify: the access token is missing.');
        }

        return $this->vault->decrypt($project->encrypted_hosting_token);
    }

    private function client(string $token): PendingRequest
    {
        return Http::withToken($token)->acceptJson()->connectTimeout(10)->timeout(30)
            ->baseUrl(rtrim((string) config('website.netlify.api_base'), '/').'/');
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        if ($response->status() === 401 || $response->status() === 403) {
            throw new HostingFailure('token_rejected', 'Netlify rejected the access token. Create a new one and reconnect.');
        }
        if ($response->status() === 404) {
            throw new HostingFailure('not_found', 'Netlify couldn\'t find this site. Check the site id or reconnect.');
        }
        if ($response->status() === 422) {
            throw new HostingFailure('rejected', 'Netlify refused the request: '.mb_substr((string) ($response->json('message') ?? $response->json('errors') ?? 'invalid request'), 0, 200));
        }
        if (! $response->successful()) {
            throw new HostingFailure('unavailable', 'Netlify is unavailable right now (HTTP '.$response->status().'). Try again shortly.');
        }

        return (array) $response->json();
    }
}
