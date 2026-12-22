<?php

declare(strict_types=1);

namespace App\Modules\Website\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Automation\Application\AutomationEvents;
use App\Modules\Feed\Fetching\SafeFetcher;
use App\Modules\Growth\Application\ProviderCosts;
use App\Modules\Media\Application\MediaStorage;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Website\Domain\WebsiteCollection;
use App\Modules\Website\Domain\WebsiteCollectionEntry;
use App\Modules\Website\Domain\WebsiteDomain;
use App\Modules\Website\Domain\WebsiteForm;
use App\Modules\Website\Domain\WebsitePage;
use App\Modules\Website\Domain\WebsitePageRevision;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Domain\WebsiteRedirect;
use App\Modules\Website\Domain\WebsiteRelease;
use App\Modules\Website\Domain\WebsiteReleaseEvent;
use App\Modules\Website\Hosting\HostingFailure;
use App\Modules\Website\Hosting\Hosts;
use App\Modules\Website\Hosting\TxtResolver;
use App\Modules\Website\Jobs\DeployWebsiteRelease;
use App\Modules\Website\Notifications\WebsiteNotification;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Hosting, immutable releases, rollback, domains and health (WEBSITE_STUDIO.md §4, §8).
 *
 * A release is built only from approved page revisions, checked by the Inspector (errors block
 * it), rendered to static files, stored as a zip with a manifest and checksum, and handed to the
 * hosting provider. Releases never change; rollback makes an earlier one live again.
 */
final class Releases
{
    public function __construct(
        private readonly Hosts $hosts,
        private readonly Inspector $inspector,
        private readonly SiteRenderer $renderer,
        private readonly MediaStorage $storage,
        private readonly SecretVault $vault,
        private readonly TxtResolver $dns,
        private readonly SafeFetcher $fetcher,
        private readonly AuditLog $audit,
    ) {}

    // --- Hosting ---

    public function connect(WorkspaceContext $ctx, WebsiteProject $project, string $provider, ?string $token, ?string $siteId): WebsiteProject
    {
        $host = $this->hosts->get($provider);
        try {
            $site = $host->connect($project, $token, $siteId);
        } catch (HostingFailure $e) {
            throw new ApiException("website.{$e->reason}", $e->getMessage(), 422);
        }
        $project->forceFill([
            'hosting_provider' => $provider, 'hosting_site_id' => $site['site_id'], 'staging_url' => $site['staging_url'],
            'encrypted_hosting_token' => $token !== null && $token !== '' ? $this->vault->encrypt($token) : null,
            'hosting_key_version' => $token !== null && $token !== '' ? $this->vault->keyVersion() : null,
            // Releases built for another host can't be restored here.
            'live_release_id' => $project->hosting_provider === $provider ? $project->live_release_id : null,
        ])->save();
        $this->audit->record('website.hosting_connected', $ctx->workspace, $project, ['provider' => $provider], $ctx->user);

        return $project;
    }

    // --- Inspection and release candidates ---

    /**
     * The pages as they would be published (approved revisions) or as currently drafted.
     *
     * @return list<array{page_id: string, path: string, title: string, in_nav: bool, sections: list<array<string, mixed>>, seo: array<string, mixed>, revision_id: string, revision_number: int, updated_at: string}>
     */
    public function candidate(WebsiteProject $project, bool $approved): array
    {
        $pages = WebsitePage::query()->where('project_id', $project->id)->orderBy('position')->get();
        $ids = $pages->pluck($approved ? 'approved_revision_id' : 'current_revision_id')->filter()->all();
        $revisions = WebsitePageRevision::query()->whereIn('id', $ids)->get()->keyBy('id');
        $out = [];
        foreach ($pages as $page) {
            $rev = $revisions->get($approved ? $page->approved_revision_id : $page->current_revision_id);
            if ($rev === null) {
                continue;
            }
            $out[] = ['page_id' => $page->id, 'path' => $page->path, 'title' => $rev->title, 'in_nav' => $page->in_nav, 'sections' => $rev->sections, 'seo' => $rev->seo,
                'revision_id' => $rev->id, 'revision_number' => $rev->number, 'updated_at' => $rev->created_at->toIso8601String()];
        }

        return $out;
    }

    /** @return list<array{severity: string, code: string, message: string, page_id: string|null}> */
    public function inspect(WebsiteProject $project, bool $approved): array
    {
        $pages = $this->candidate($project, $approved);
        $findings = $this->inspector->inspect($project, $pages, $approved);
        if ($approved) {
            $included = array_column($pages, 'page_id');
            foreach (WebsitePage::query()->where('project_id', $project->id)->orderBy('position')->get() as $page) {
                if (! in_array($page->id, $included, true)) {
                    $findings[] = ['severity' => 'info', 'code' => 'not_approved', 'message' => "\"{$page->title}\" isn't approved yet, so it won't be published.", 'page_id' => $page->id];
                } elseif ($page->current_revision_id !== $page->approved_revision_id) {
                    $findings[] = ['severity' => 'info', 'code' => 'unapproved_changes', 'message' => "\"{$page->title}\" has changes waiting for approval; the approved version will be published.", 'page_id' => $page->id];
                }
            }
        }

        return $findings;
    }

    /** One page rendered for the in-app preview (sandboxed, no scripts, temporary image links). */
    public function preview(WebsiteProject $project, WebsitePage $page, ?WebsitePageRevision $revision): string
    {
        $revision ??= $page->current_revision_id !== null ? WebsitePageRevision::query()->find($page->current_revision_id) : null;
        $entry = ['path' => $page->path, 'title' => $revision->title ?? $page->title, 'sections' => $revision->sections ?? [], 'seo' => $revision->seo ?? []];
        $nav = WebsitePage::query()->where('project_id', $project->id)->where('in_nav', true)->orderBy('position')->get()
            ->map(fn (WebsitePage $p): array => ['path' => $p->path, 'title' => $p->title])->values()->all();
        $nav = array_values($nav);

        return $this->renderer->page($this->site($project, [$entry], $nav, true, ''), $entry);
    }

    // --- Releases ---

    public function create(WorkspaceContext $ctx, WebsiteProject $project, ?string $note): WebsiteRelease
    {
        $host = $this->hosts->get($project->hosting_provider);
        if (WebsiteRelease::query()->where('project_id', $project->id)->whereIn('status', ['building', 'deploying'])->exists()) {
            throw new ApiException('website.release_in_progress', 'A release is already being deployed. Wait for it to finish.', 409);
        }
        $findings = $this->inspect($project, true);
        $errors = array_values(array_filter($findings, fn (array $f): bool => $f['severity'] === 'error'));
        if ($errors !== []) {
            throw new ApiException('website.release_blocked', 'Fix the problems below before publishing.', 422, ['findings' => $errors]);
        }
        $pages = $this->candidate($project, true);
        $basePath = $host->basePath($project);
        $nav = array_values(array_map(fn (array $p): array => ['path' => $p['path'], 'title' => $p['title']], array_filter($pages, fn (array $p): bool => $p['in_nav'])));
        $site = $this->site($project, $pages, $nav, false, $basePath);
        $files = [];
        foreach ($pages as $p) {
            $files[$p['path'] === '/' ? 'index.html' : ltrim($p['path'], '/').'/index.html'] = $this->renderer->page($site, $p);
        }
        // Render published CMS collection index and entry pages using the same script-free renderer.
        $llmsEntries = [];
        foreach (WebsiteCollection::query()->where('project_id', $project->id)->orderBy('slug')->get() as $collection) {
            $entries = WebsiteCollectionEntry::query()->where('collection_id', $collection->id)->where('status', 'published')->orderByDesc('published_at')->get();
            if ($entries->isEmpty()) {
                continue;
            }
            $files["{$collection->slug}/index.html"] = $this->renderer->page($site, [
                'path' => "/{$collection->slug}",
                'title' => $collection->name,
                'seo' => ['description' => (string) ($collection->description ?? '')],
                'sections' => [[
                    'type' => 'features',
                    'heading' => $collection->name,
                    'items' => $entries->map(fn (WebsiteCollectionEntry $e): array => [
                        'title' => $e->title,
                        'body' => trim(($e->summary ?? '').' '."/{$collection->slug}/{$e->slug}"),
                    ])->all(),
                ]],
            ]);
            foreach ($entries as $entry) {
                $llmsEntries[] = [
                    'title' => $entry->title,
                    'path' => "/{$collection->slug}/{$entry->slug}",
                    'summary' => (string) ($entry->summary ?? ''),
                ];
                $files["{$collection->slug}/{$entry->slug}/index.html"] = $this->renderer->page($site, [
                    'path' => "/{$collection->slug}/{$entry->slug}",
                    'title' => $entry->title,
                    'seo' => ['description' => (string) ($entry->summary ?? '')],
                    'is_article' => true,
                    'author_name' => $entry->author_name,
                    'updated_at' => $entry->updated_at->toIso8601String(),
                    'sections' => [[
                        'type' => 'text',
                        'heading' => $entry->author_name !== null && $entry->author_name !== '' ? "By {$entry->author_name}" : '',
                        'body' => $entry->body,
                    ]],
                ]);
            }
        }
        $files['404.html'] = $this->renderer->notFound($site);
        $files['assets/site.css'] = $this->renderer->css($project->theme);
        $files['sitemap.xml'] = $this->renderer->sitemap($site, $pages);
        $files['robots.txt'] = $this->renderer->robots($site);
        $files['llms.txt'] = $this->renderer->llmsTxt($site, $pages, $llmsEntries);
        $redirects = array_values(WebsiteRedirect::query()->where('project_id', $project->id)->orderBy('from_path')->get()
            ->map(fn (WebsiteRedirect $r): array => ['from' => $r->from_path, 'to' => $r->to, 'status' => $r->status_code])->all());
        if ($redirects !== []) {
            $files['_redirects'] = $this->renderer->redirects($redirects);
        }
        foreach ($this->mediaFor($pages) as $asset) {
            $files['assets/media/'.self::mediaName($asset)] = $this->storage->read($asset->storage_key);
        }
        $size = array_sum(array_map('strlen', $files));
        if ($size > (int) config('website.limits.release_bytes')) {
            throw new ApiException('website.release_too_large', 'This site is too large to publish. Use smaller images.', 422);
        }
        $zip = ZipWriter::build($files);
        $manifest = [];
        foreach ($files as $path => $contents) {
            $manifest[] = ['path' => $path, 'sha256' => hash('sha256', $contents), 'size' => strlen($contents)];
        }
        usort($manifest, fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

        $release = DB::transaction(function () use ($ctx, $project, $host, $zip, $manifest, $redirects, $pages, $findings, $note): WebsiteRelease {
            $number = (int) WebsiteRelease::query()->where('project_id', $project->id)->lockForUpdate()->max('number') + 1;
            $key = "websites/{$project->workspace_id}/{$project->id}/releases/{$number}-".Str::lower(Str::random(8)).'.zip';
            $this->storage->put($key, $zip, 'application/zip');
            $release = WebsiteRelease::query()->create([
                'workspace_id' => $project->workspace_id, 'project_id' => $project->id, 'number' => $number, 'provider' => $host->key(), 'status' => 'deploying',
                'storage_key' => $key, 'checksum_sha256' => hash('sha256', $zip), 'size_bytes' => strlen($zip), 'manifest' => $manifest, 'redirects' => $redirects,
                'pages' => array_map(fn (array $p): array => ['page_id' => $p['page_id'], 'path' => $p['path'], 'title' => $p['title'], 'revision_id' => $p['revision_id'], 'revision_number' => $p['revision_number']], $pages),
                'findings' => array_values(array_map(fn (array $f): array => ['severity' => $f['severity'], 'code' => $f['code'], 'message' => $f['message']], array_filter($findings, fn (array $f): bool => $f['severity'] === 'warning'))),
                'note' => $note !== null ? Sections::text($note, 255) : null, 'created_by' => $ctx->user->id,
            ]);
            $this->event($release, 'created', "Release {$number} was built with ".count($pages).' page(s).', $ctx->user->id);

            return $release;
        });
        $this->audit->record('website.release_created', $ctx->workspace, $release, ['number' => $release->number, 'checksum' => $release->checksum_sha256], $ctx->user);
        DeployWebsiteRelease::dispatch($release->id);

        return $release->refresh();
    }

    /**
     * One deployment step, run by the job: upload, then poll until the host reports ready or failed.
     *
     * @return bool true when finished (ready or failed), false to check again later
     */
    public function advance(WebsiteRelease $release): bool
    {
        if (! in_array($release->status, ['deploying', 'building'], true)) {
            return true;
        }
        $project = WebsiteProject::query()->findOrFail($release->project_id);
        $release->increment('attempts');
        try {
            $host = $this->hosts->get($release->provider);
            if ($release->provider_deploy_id === null) {
                $result = $host->deploy($project, $release, $this->storage->read($release->storage_key));
                $release->forceFill(['provider_deploy_id' => $result['deploy_id'], 'url' => $result['url']])->save();
                $state = ['state' => $result['state'], 'url' => $result['url'], 'error' => null];
            } else {
                $state = $host->status($project, $release);
            }
        } catch (HostingFailure|ApiException $e) {
            $this->fail($release, $project, $e->getMessage());

            return true;
        } catch (Throwable $e) {
            report($e);
            if ($release->attempts >= 5) {
                $this->fail($release, $project, 'The hosting provider couldn\'t be reached.');

                return true;
            }

            return false;
        }
        if ($state['state'] === 'error') {
            $this->fail($release, $project, $state['error'] ?? 'The hosting provider rejected the release.');

            return true;
        }
        if ($state['state'] === 'ready') {
            $release->forceFill(['status' => 'ready', 'ready_at' => now(), 'url' => $state['url'] ?? $release->url])->save();
            $project->forceFill(['live_release_id' => $release->id, 'health_status' => null, 'health_error' => null])->save();
            $this->event($release, 'deployed', "Release {$release->number} is live.", $release->created_by);
            ProviderCosts::websiteReleaseDeployed($release);
            app(AutomationEvents::class)->emit('website.release_deployed', $project->workspace_id, "website.release:{$release->id}", [
                'project_id' => $project->id,
                'release_id' => $release->id,
                'brand_id' => $project->brand_id,
                'title' => "{$project->name} release #{$release->number} deployed",
                'url' => $release->url ?? '',
                'service' => 'website',
            ]);

            return true;
        }
        if ($release->attempts >= 40) {
            $this->fail($release, $project, 'The hosting provider took too long to finish the release.');

            return true;
        }

        return false;
    }

    public function rollback(WorkspaceContext $ctx, WebsiteProject $project, WebsiteRelease $release, string $reason): WebsiteProject
    {
        if ($release->status !== 'ready' || $release->provider !== $project->hosting_provider) {
            throw new ApiException('website.rollback_unavailable', 'Only a finished release on the current host can be restored.', 409);
        }
        if ($project->live_release_id === $release->id) {
            throw new ApiException('website.already_live', 'This release is already live.', 409);
        }
        try {
            $this->hosts->get($project->hosting_provider)->restore($project, $release);
        } catch (HostingFailure $e) {
            throw new ApiException("website.{$e->reason}", $e->getMessage(), 502);
        }
        $from = $project->live_release_id !== null ? WebsiteRelease::query()->find($project->live_release_id)?->number : null;
        $project->forceFill(['live_release_id' => $release->id])->save();
        $this->event($release, 'rolled_back', 'Rolled back '.($from !== null ? "from release {$from} " : '')."to release {$release->number}.", $ctx->user->id, $reason);
        $this->audit->record('website.rolled_back', $ctx->workspace, $release, ['number' => $release->number, 'from' => $from, 'reason' => $reason], $ctx->user);

        return $project;
    }

    // --- Domains ---

    public function addDomain(WorkspaceContext $ctx, WebsiteProject $project, string $hostname): WebsiteDomain
    {
        $hostname = rtrim(strtolower(trim($hostname)), '.');
        $own = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if (strlen($hostname) > 253 || preg_match('/^(?=.{4,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $hostname) !== 1
            || str_ends_with($hostname, '.netlify.app') || ($own !== '' && ($hostname === $own || str_ends_with($hostname, ".{$own}")))) {
            throw new ApiException('validation_failed', 'Enter a domain you own, like www.example.com.', 422, ['fields' => ['hostname' => ['Enter a domain you own, like www.example.com.']]]);
        }
        $existing = WebsiteDomain::query()->where('hostname', $hostname)->first();
        if ($existing !== null) {
            $stale = $existing->status === 'pending' && $existing->token_expires_at->isPast() && $existing->project_id !== $project->id;
            if (! $stale) {
                throw new ApiException('website.domain_taken', $existing->project_id === $project->id ? 'This domain is already added.' : 'This domain is connected to another site. If it\'s yours, remove it there first.', 409);
            }
            $existing->delete();
        }
        $domain = WebsiteDomain::query()->create([
            'workspace_id' => $ctx->workspace->id, 'project_id' => $project->id, 'hostname' => $hostname,
            'encrypted_token' => encrypt(Str::lower(Str::random(32))), 'token_expires_at' => now()->addHours((int) config('website.verification.token_hours')),
            'is_primary' => ! WebsiteDomain::query()->where('project_id', $project->id)->exists(),
        ]);
        $this->audit->record('website.domain_added', $ctx->workspace, $domain, ['hostname' => $hostname], $ctx->user);

        return $domain;
    }

    public function regenerateToken(WebsiteDomain $domain): WebsiteDomain
    {
        if ($domain->status !== 'pending' && $domain->status !== 'failed') {
            throw new ApiException('website.domain_verified', 'This domain is already verified.', 409);
        }
        $domain->forceFill(['encrypted_token' => encrypt(Str::lower(Str::random(32))), 'token_expires_at' => now()->addHours((int) config('website.verification.token_hours')), 'status' => 'pending', 'last_error' => null])->save();

        return $domain;
    }

    public function verify(WorkspaceContext $ctx, WebsiteProject $project, WebsiteDomain $domain): WebsiteDomain
    {
        if ($domain->verified_at === null) {
            if ($domain->token_expires_at->isPast()) {
                throw new ApiException('website.token_expired', 'This verification code has expired. Create a new one and update the DNS record.', 409);
            }
            $name = config('website.verification.record_prefix').'.'.$domain->hostname;
            $expected = config('website.verification.value_prefix').decrypt($domain->encrypted_token);
            $found = in_array($expected, array_map('trim', $this->dns->txt($name)), true);
            $domain->forceFill(['checked_at' => now(), 'status' => $found ? 'verified' : 'failed', 'verified_at' => $found ? now() : null,
                'last_error' => $found ? null : "No TXT record {$name} with the expected value was found yet. DNS changes can take a while."])->save();
            if (! $found) {
                return $domain;
            }
            $this->audit->record('website.domain_verified', $ctx->workspace, $domain, ['hostname' => $domain->hostname], $ctx->user);
        }
        $this->attach($project, $domain);

        return $domain->refresh();
    }

    public function removeDomain(WorkspaceContext $ctx, WebsiteProject $project, WebsiteDomain $domain): void
    {
        if ($domain->status === 'active' && $project->hosting_provider !== null) {
            try {
                $this->hosts->get($project->hosting_provider)->detachDomain($project, $domain);
            } catch (HostingFailure $e) {
                throw new ApiException("website.{$e->reason}", $e->getMessage(), 502);
            }
        }
        $this->audit->record('website.domain_removed', $ctx->workspace, $domain, ['hostname' => $domain->hostname], $ctx->user);
        $domain->delete();
        if ($domain->is_primary) {
            WebsiteDomain::query()->where('project_id', $project->id)->orderBy('created_at')->first()?->forceFill(['is_primary' => true])->save();
        }
    }

    /** Attaches a verified domain to the host and records its certificate state. */
    private function attach(WebsiteProject $project, WebsiteDomain $domain): void
    {
        if ($project->hosting_provider === null) {
            return;
        }
        try {
            $host = $this->hosts->get($project->hosting_provider);
            if ($domain->status !== 'active') {
                $host->attachDomain($project, $domain);
            }
            $domain->forceFill(['status' => 'active', 'ssl_status' => $host->sslStatus($project, $domain), 'last_error' => null, 'checked_at' => now()])->save();
        } catch (HostingFailure $e) {
            $domain->forceFill(['last_error' => $e->getMessage(), 'checked_at' => now()])->save();
        }
    }

    // --- Health ---

    public function checkHealth(WebsiteProject $project): WebsiteProject
    {
        $release = $project->live_release_id !== null ? WebsiteRelease::query()->find($project->live_release_id) : null;
        if ($release === null) {
            return $project;
        }
        $before = $project->health_status;
        [$status, $error] = ['ok', null];
        if ($project->hosting_provider === 'simulated') {
            if ($this->storage->size($release->storage_key) === null) {
                [$status, $error] = ['down', 'The release files are missing.'];
            }
        } else {
            try {
                $result = $this->fetcher->get((string) $this->liveUrl($project), ['text/html'], 2 * 1024 * 1024);
                if ($result->status >= 400) {
                    [$status, $error] = ['down', "The site answered with HTTP {$result->status}."];
                }
            } catch (Throwable $e) {
                [$status, $error] = ['down', mb_substr('The site couldn\'t be reached: '.$e->getMessage(), 0, 250)];
            }
            foreach (WebsiteDomain::query()->where('project_id', $project->id)->whereIn('status', ['verified', 'active'])->get() as $domain) {
                $this->attach($project, $domain);
            }
        }
        $project->forceFill(['health_status' => $status, 'health_error' => $error, 'health_checked_at' => now()])->save();
        if ($status === 'down' && $before !== 'down') {
            WebsiteNotification::members($project->workspace_id, 'website.publish', $project->id, "{$project->name} looks down: {$error}", 'publish');
        }

        return $project;
    }

    /** The public address: the primary active domain, or the host's staging address. */
    public function liveUrl(WebsiteProject $project): ?string
    {
        $domain = WebsiteDomain::query()->where('project_id', $project->id)->where('status', 'active')->orderByDesc('is_primary')->first();

        return $domain !== null ? "https://{$domain->hostname}" : $project->staging_url;
    }

    // --- Helpers ---

    /**
     * @param  list<array{path: string, title: string, sections: list<array<string, mixed>>, seo: array<string, mixed>}>  $pages
     * @param  list<array{path: string, title: string}>  $nav
     * @return array{site_name: string, locale: string, theme: array<string, string>, base_path: string, base_url: string|null, form_action: string, preview: bool, nav: list<array{path: string, title: string}>, media: array<string, array{src: string, alt: string, width: int|null, height: int|null}>, forms: array<string, WebsiteForm>}
     */
    private function site(WebsiteProject $project, array $pages, array $nav, bool $preview, string $basePath): array
    {
        $media = [];
        foreach ($this->mediaFor($pages) as $asset) {
            $media[$asset->id] = [
                'src' => $preview ? $this->storage->temporaryUrl($asset->storage_key, now()->addMinutes(30)) : $basePath.'/assets/media/'.self::mediaName($asset),
                'alt' => (string) $asset->alt_text, 'width' => $asset->width, 'height' => $asset->height,
            ];
        }

        return [
            'site_name' => $project->name, 'locale' => $project->locale, 'theme' => $project->theme, 'base_path' => $basePath,
            'base_url' => $preview ? null : $this->liveUrl($project), 'form_action' => (string) config('website.public_api_url'), 'preview' => $preview,
            'nav' => $nav, 'media' => $media,
            'forms' => WebsiteForm::query()->where('project_id', $project->id)->where('status', 'active')->get()->keyBy('id')->all(),
        ];
    }

    /**
     * @param  list<array{sections: list<array<string, mixed>>, seo: array<string, mixed>}>  $pages
     * @return list<MediaAsset>
     */
    private function mediaFor(array $pages): array
    {
        $ids = [];
        foreach ($pages as $p) {
            foreach ($p['sections'] as $s) {
                if (is_string($s['image_id'] ?? null)) {
                    $ids[] = $s['image_id'];
                }
            }
            if (is_string($p['seo']['og_image_id'] ?? null)) {
                $ids[] = $p['seo']['og_image_id'];
            }
        }

        return array_values(MediaAsset::query()->whereIn('id', array_unique($ids))->where('origin', 'library')->get()->all());
    }

    private static function mediaName(MediaAsset $asset): string
    {
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$asset->mime_type ?? $asset->declared_mime] ?? 'bin';

        return "{$asset->id}.{$ext}";
    }

    private function fail(WebsiteRelease $release, WebsiteProject $project, string $message): void
    {
        $release->forceFill(['status' => 'failed', 'error' => mb_substr($message, 0, 250)])->save();
        $this->event($release, 'failed', "Release {$release->number} failed: ".mb_substr($message, 0, 200), $release->created_by);
        WebsiteNotification::members($project->workspace_id, 'website.publish', $project->id, "Release {$release->number} of {$project->name} failed: {$message}", 'publish');
    }

    private function event(WebsiteRelease $release, string $type, string $message, ?string $actorId, ?string $reason = null): void
    {
        WebsiteReleaseEvent::query()->create([
            'workspace_id' => $release->workspace_id, 'project_id' => $release->project_id, 'release_id' => $release->id,
            'type' => $type, 'message' => mb_substr($message, 0, 255), 'reason' => $reason !== null ? Sections::text($reason, 500) : null, 'actor_id' => $actorId,
        ]);
    }
}
