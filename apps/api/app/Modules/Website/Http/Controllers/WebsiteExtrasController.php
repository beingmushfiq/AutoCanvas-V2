<?php

declare(strict_types=1);

namespace App\Modules\Website\Http\Controllers;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Website\Application\Projects;
use App\Modules\Website\Application\Releases;
use App\Modules\Website\Application\Sections;
use App\Modules\Website\Application\SiteRenderer;
use App\Modules\Website\Application\WebsitePresenter;
use App\Modules\Website\Application\ZipWriter;
use App\Modules\Website\Domain\WebsiteAnalyticsDaily;
use App\Modules\Website\Domain\WebsiteCollection;
use App\Modules\Website\Domain\WebsiteCollectionEntry;
use App\Modules\Website\Domain\WebsiteForm;
use App\Modules\Website\Domain\WebsiteMilestone;
use App\Modules\Website\Domain\WebsitePage;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Domain\WebsiteRedirect;
use App\Modules\Website\Domain\WebsiteRelease;
use App\Modules\Website\Domain\WebsiteTemplate;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Stage 16 Website Studio extensions: reusable templates, CMS collections & scheduled entries,
 * privacy-aware first-party analytics (no cookies, IP or user-agent), and client handover ZIP.
 */
final class WebsiteExtrasController
{
    public function __construct(
        private readonly Projects $projects,
        private readonly Releases $releases,
        private readonly SiteRenderer $renderer,
        private readonly WebsitePresenter $present,
        private readonly AuditLog $audit,
    ) {}

    // --- Reusable page & section templates ---

    public function templates(WorkspaceContext $ctx): JsonResponse
    {
        $rows = WebsiteTemplate::query()->where('workspace_id', $ctx->workspace->id)->orderByDesc('created_at')->get();

        return new JsonResponse(['data' => $rows->map(fn (WebsiteTemplate $t): array => $this->templateData($t))->all()]);
    }

    public function storeTemplate(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(['page', 'section'])],
            'description' => ['sometimes', 'nullable', 'string', 'max:300'],
            'sections' => ['required', 'array', 'min:1', 'max:20'],
        ]);
        foreach ($data['sections'] as $section) {
            if (is_array($section) && ($section['type'] ?? null) === 'form') {
                throw new ApiException('validation_failed', 'Reusable templates cannot include site-specific forms. Add the form after creating a page.', 422, ['fields' => ['sections' => ['Form sections cannot be saved in reusable templates.']]]);
            }
        }
        $sections = Sections::normalize($data['sections'], $ctx->workspace->id, '');
        $template = WebsiteTemplate::query()->create([
            'workspace_id' => $ctx->workspace->id,
            'name' => trim((string) $data['name']),
            'kind' => (string) $data['kind'],
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
            'sections' => $sections,
            'created_by' => $ctx->user->id,
        ]);
        $this->audit->record('website.template_created', $ctx->workspace, $template, ['kind' => $template->kind], $ctx->user);

        return new JsonResponse(['data' => $this->templateData($template)], 201);
    }

    public function destroyTemplate(WorkspaceContext $ctx, Workspace $workspace, string $template): Response
    {
        $row = WebsiteTemplate::query()->where('workspace_id', $ctx->workspace->id)->whereKey($template)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
        $this->audit->record('website.template_deleted', $ctx->workspace, $row, [], $ctx->user);
        $row->delete();

        return new Response(null, 204);
    }

    public function createPageFromTemplate(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $data = $request->validate([
            'template_id' => ['required', 'uuid'],
            'path' => ['required', 'string', 'max:160'],
            'title' => ['required', 'string', 'max:200'],
            'in_nav' => ['sometimes', 'boolean'],
        ]);
        $template = WebsiteTemplate::query()->where('workspace_id', $ctx->workspace->id)->whereKey($data['template_id'])->first()
            ?? throw new ApiException('validation_failed', 'Choose a template from this workspace.', 422, ['fields' => ['template_id' => ['Not found in this workspace.']]]);
        $page = $this->projects->savePage($ctx, $p, null, [
            'path' => (string) $data['path'],
            'title' => (string) $data['title'],
            'in_nav' => (bool) ($data['in_nav'] ?? true),
            'sections' => $template->sections,
            'note' => "Created from template \"{$template->name}\"",
        ]);

        return new JsonResponse(['data' => $this->present->page($page)], 201);
    }

    // --- CMS collections ---

    public function collections(WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $rows = WebsiteCollection::query()->where('project_id', $p->id)->orderBy('name')->get();

        return new JsonResponse(['data' => $rows->map(fn (WebsiteCollection $c): array => $this->collectionData($c))->all()]);
    }

    public function storeCollection(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['sometimes', 'string', 'max:80', 'regex:/^[a-z0-9-]+$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);
        $slug = (string) ($data['slug'] ?? Str::slug((string) $data['name']));
        if ($slug === '' || WebsiteCollection::query()->where('project_id', $p->id)->where('slug', $slug)->exists()) {
            throw new ApiException('validation_failed', 'Choose a unique collection slug.', 422, ['fields' => ['slug' => ['Slug must be unique within this site.']]]);
        }
        $collection = WebsiteCollection::query()->create([
            'workspace_id' => $ctx->workspace->id,
            'project_id' => $p->id,
            'name' => trim((string) $data['name']),
            'slug' => $slug,
            'description' => isset($data['description']) ? trim((string) $data['description']) : null,
        ]);
        $this->audit->record('website.collection_created', $ctx->workspace, $collection, ['slug' => $slug], $ctx->user);

        return new JsonResponse(['data' => $this->collectionData($collection)], 201);
    }

    public function updateCollection(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $collection): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $c = $this->collection($p, $collection);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);
        $c->fill($data)->save();

        return new JsonResponse(['data' => $this->collectionData($c->refresh())]);
    }

    public function destroyCollection(WorkspaceContext $ctx, Workspace $workspace, string $project, string $collection): Response
    {
        $p = $this->project($ctx, $project);
        $c = $this->collection($p, $collection);
        $this->audit->record('website.collection_deleted', $ctx->workspace, $c, ['slug' => $c->slug], $ctx->user);
        $c->delete();

        return new Response(null, 204);
    }

    // --- CMS collection entries ---

    public function entries(WorkspaceContext $ctx, Workspace $workspace, string $project, string $collection): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $c = $this->collection($p, $collection);
        $rows = WebsiteCollectionEntry::query()->where('collection_id', $c->id)->orderByDesc('created_at')->get();

        return new JsonResponse(['data' => $rows->map(fn (WebsiteCollectionEntry $e): array => $this->entryData($e))->all()]);
    }

    public function storeEntry(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $collection): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $c = $this->collection($p, $collection);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['sometimes', 'string', 'max:120', 'regex:/^[a-z0-9-]+$/'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:20000'],
            'author_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(['draft', 'scheduled', 'published'])],
            'publish_at' => ['sometimes', 'nullable', 'date'],
        ]);
        $slug = (string) ($data['slug'] ?? Str::slug((string) $data['title']));
        if ($slug === '' || WebsiteCollectionEntry::query()->where('collection_id', $c->id)->where('slug', $slug)->exists()) {
            throw new ApiException('validation_failed', 'Choose a unique entry slug.', 422, ['fields' => ['slug' => ['Slug must be unique in this collection.']]]);
        }
        $status = (string) ($data['status'] ?? 'draft');
        if ($status === 'scheduled' && empty($data['publish_at'])) {
            throw new ApiException('validation_failed', 'Choose a publish date for scheduled entries.', 422, ['fields' => ['publish_at' => ['Required when status is scheduled.']]]);
        }
        $entry = WebsiteCollectionEntry::query()->create([
            'workspace_id' => $ctx->workspace->id,
            'project_id' => $p->id,
            'collection_id' => $c->id,
            'slug' => $slug,
            'title' => trim((string) $data['title']),
            'summary' => isset($data['summary']) ? trim((string) $data['summary']) : null,
            'body' => (string) $data['body'],
            'author_name' => isset($data['author_name']) ? trim((string) $data['author_name']) : null,
            'status' => $status,
            'publish_at' => $data['publish_at'] ?? null,
            'published_at' => $status === 'published' ? now() : null,
            'created_by' => $ctx->user->id,
        ]);
        $this->audit->record('website.entry_created', $ctx->workspace, $entry, ['collection' => $c->slug, 'status' => $status], $ctx->user);

        return new JsonResponse(['data' => $this->entryData($entry)], 201);
    }

    public function updateEntry(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $collection, string $entry): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $c = $this->collection($p, $collection);
        $row = WebsiteCollectionEntry::query()->where('collection_id', $c->id)->whereKey($entry)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:500'],
            'body' => ['sometimes', 'string', 'max:20000'],
            'author_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(['draft', 'scheduled', 'published'])],
            'publish_at' => ['sometimes', 'nullable', 'date'],
        ]);
        if (($data['status'] ?? $row->status) === 'scheduled' && empty($data['publish_at'] ?? $row->publish_at)) {
            throw new ApiException('validation_failed', 'Choose a publish date for scheduled entries.', 422, ['fields' => ['publish_at' => ['Required when status is scheduled.']]]);
        }
        if (($data['status'] ?? null) === 'published' && $row->published_at === null) {
            $data['published_at'] = now();
        }
        $row->fill($data)->save();

        return new JsonResponse(['data' => $this->entryData($row->refresh())]);
    }

    public function destroyEntry(WorkspaceContext $ctx, Workspace $workspace, string $project, string $collection, string $entry): Response
    {
        $p = $this->project($ctx, $project);
        $c = $this->collection($p, $collection);
        $row = WebsiteCollectionEntry::query()->where('collection_id', $c->id)->whereKey($entry)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
        $this->audit->record('website.entry_deleted', $ctx->workspace, $row, ['collection' => $c->slug], $ctx->user);
        $row->delete();

        return new Response(null, 204);
    }

    // --- Privacy-aware first-party site analytics ---

    public function analytics(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $days = (int) $request->query('days', '30');
        if (! in_array($days, [7, 30, 90], true)) {
            $days = 30;
        }
        $since = now()->subDays($days - 1)->toDateString();
        $rows = WebsiteAnalyticsDaily::query()->where('project_id', $p->id)->where('day', '>=', $since)->get();

        $daily = [];
        $paths = [];
        $referrers = [];
        $total = 0;
        foreach ($rows as $row) {
            $day = substr((string) $row->day, 0, 10);
            $daily[$day] = ($daily[$day] ?? 0) + $row->views;
            $paths[$row->path] = ($paths[$row->path] ?? 0) + $row->views;
            if ($row->referrer_host !== '') {
                $referrers[$row->referrer_host] = ($referrers[$row->referrer_host] ?? 0) + $row->views;
            }
            $total += $row->views;
        }
        ksort($daily);
        arsort($paths);
        arsort($referrers);

        return new JsonResponse(['data' => [
            'days' => $days,
            'total_views' => $total,
            'privacy_note' => 'First-party daily aggregates only. No cookies, IP addresses, or user-agent fingerprints are stored.',
            'daily' => array_map(fn (string $d, int $v): array => ['day' => $d, 'views' => $v], array_keys($daily), array_values($daily)),
            'top_paths' => array_map(fn (string $path, int $v): array => ['path' => $path, 'views' => $v], array_keys(array_slice($paths, 0, 10, true)), array_values(array_slice($paths, 0, 10, true))),
            'top_referrers' => array_map(fn (string $host, int $v): array => ['host' => $host, 'views' => $v], array_keys(array_slice($referrers, 0, 10, true)), array_values(array_slice($referrers, 0, 10, true))),
        ]]);
    }

    /** Public ingestion endpoint: records only daily path + referrer-host aggregates (no PII). */
    public function ingestAnalytics(Request $request, string $slug): Response
    {
        $project = WebsiteProject::query()->where('slug', $slug)->first();
        if ($project === null) {
            return new Response(null, 404);
        }
        $data = $request->validate([
            'path' => ['required', 'string', 'max:200'],
            'referrer' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $path = mb_substr('/'.ltrim(explode('?', (string) $data['path'])[0], '/'), 0, 200);
        $host = '';
        if (! empty($data['referrer'])) {
            $parsed = parse_url((string) $data['referrer'], PHP_URL_HOST);
            $host = is_string($parsed) ? mb_substr(strtolower($parsed), 0, 120) : '';
        }
        $day = now()->toDateString();

        DB::transaction(function () use ($project, $day, $path, $host): void {
            $row = WebsiteAnalyticsDaily::query()->firstOrCreate(
                ['project_id' => $project->id, 'day' => $day, 'path' => $path, 'referrer_host' => $host],
                ['workspace_id' => $project->workspace_id, 'views' => 0],
            );
            $row->increment('views');
        });

        return new Response(null, 204);
    }

    // --- Client handover ZIP export (no secrets, no form submission PII) ---

    public function exportHandover(WorkspaceContext $ctx, Workspace $workspace, string $project): Response
    {
        $p = $this->project($ctx, $project);
        $pages = $this->releases->candidate($p, true);
        $collections = WebsiteCollection::query()->where('project_id', $p->id)->orderBy('slug')->get();
        $collectionPayload = $collections->map(fn (WebsiteCollection $c): array => [
            'name' => $c->name,
            'slug' => $c->slug,
            'description' => $c->description,
            'entries' => WebsiteCollectionEntry::query()->where('collection_id', $c->id)->orderBy('slug')->get()
                ->map(fn (WebsiteCollectionEntry $e): array => [
                    'slug' => $e->slug, 'title' => $e->title, 'summary' => $e->summary, 'body' => $e->body,
                    'author_name' => $e->author_name, 'status' => $e->status, 'published_at' => $e->published_at?->toIso8601String(),
                ])->all(),
        ])->all();

        $handover = [
            'exported_at' => now()->toIso8601String(),
            'project' => [
                'id' => $p->id, 'name' => $p->name, 'slug' => $p->slug, 'site_type' => $p->site_type,
                'locale' => $p->locale, 'client_name' => $p->client_name, 'brief' => $p->brief,
                'theme' => $p->theme, 'maintenance_plan' => $p->maintenance_plan,
                'next_review_on' => $p->next_review_on?->toDateString(),
                'hosting_provider' => $p->hosting_provider,
                'staging_url' => $p->staging_url,
            ],
            'pages' => WebsitePage::query()->where('project_id', $p->id)->orderBy('position')->get()
                ->map(fn (WebsitePage $pg): array => ['path' => $pg->path, 'title' => $pg->title, 'status' => $pg->status, 'in_nav' => $pg->in_nav])->all(),
            'approved_pages' => $pages,
            'collections' => $collectionPayload,
            'forms' => WebsiteForm::query()->where('project_id', $p->id)->get()
                ->map(fn (WebsiteForm $f): array => ['name' => $f->name, 'fields' => $f->fields, 'consent_text' => $f->consent_text, 'status' => $f->status])->all(),
            'redirects' => WebsiteRedirect::query()->where('project_id', $p->id)->orderBy('from_path')->get()
                ->map(fn (WebsiteRedirect $r): array => ['from_path' => $r->from_path, 'to' => $r->to, 'status_code' => $r->status_code])->all(),
            'milestones' => WebsiteMilestone::query()->where('project_id', $p->id)->orderBy('position')->get()
                ->map(fn (WebsiteMilestone $m): array => ['title' => $m->title, 'due_on' => $m->due_on?->toDateString(), 'status' => $m->status])->all(),
            'releases' => WebsiteRelease::query()->where('project_id', $p->id)->orderByDesc('number')->limit(20)->get()
                ->map(fn (WebsiteRelease $r): array => ['number' => $r->number, 'status' => $r->status, 'checksum_sha256' => $r->checksum_sha256, 'ready_at' => $r->ready_at?->toIso8601String()])->all(),
        ];

        $files = [
            'README.txt' => "Client handover package for {$p->name}\nExported: ".now()->toIso8601String()."\nContains site schema, approved page HTML, CMS collections, redirects, and release history.\nHosting credentials and form submission personal data are intentionally excluded.\n",
            'handover.json' => (string) json_encode($handover, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'site/assets/site.css' => $this->renderer->css($p->theme),
        ];

        $nav = array_values(array_map(fn (array $pg): array => ['path' => $pg['path'], 'title' => $pg['title']], array_filter($pages, fn (array $pg): bool => $pg['in_nav'])));
        $site = [
            'site_name' => $p->name, 'locale' => $p->locale, 'theme' => $p->theme, 'base_path' => '',
            'base_url' => $this->releases->liveUrl($p), 'form_action' => (string) config('website.public_api_url'),
            'preview' => false, 'nav' => $nav, 'media' => [], 'forms' => [],
        ];
        foreach ($pages as $pg) {
            $files['site/'.($pg['path'] === '/' ? 'index.html' : ltrim($pg['path'], '/').'/index.html')] = $this->renderer->page($site, $pg);
        }

        $zip = ZipWriter::build($files);
        $this->audit->record('website.exported', $ctx->workspace, $p, ['pages' => count($pages), 'collections' => $collections->count()], $ctx->user);

        return new Response($zip, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($p->name).'-handover.zip"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    // --- Helpers ---

    private function project(WorkspaceContext $ctx, string $id): WebsiteProject
    {
        return WebsiteProject::query()->where('workspace_id', $ctx->workspace->id)->whereKey($id)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
    }

    private function collection(WebsiteProject $p, string $id): WebsiteCollection
    {
        return WebsiteCollection::query()->where('project_id', $p->id)->whereKey($id)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
    }

    /** @return array<string, mixed> */
    private function templateData(WebsiteTemplate $t): array
    {
        return [
            'id' => $t->id, 'name' => $t->name, 'kind' => $t->kind, 'description' => $t->description,
            'sections' => $t->sections, 'created_at' => $t->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function collectionData(WebsiteCollection $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->name, 'slug' => $c->slug, 'description' => $c->description,
            'entry_count' => WebsiteCollectionEntry::query()->where('collection_id', $c->id)->count(),
            'created_at' => $c->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function entryData(WebsiteCollectionEntry $e): array
    {
        return [
            'id' => $e->id, 'collection_id' => $e->collection_id, 'slug' => $e->slug, 'title' => $e->title,
            'summary' => $e->summary, 'body' => $e->body, 'author_name' => $e->author_name,
            'status' => $e->status, 'publish_at' => $e->publish_at?->toIso8601String(),
            'published_at' => $e->published_at?->toIso8601String(), 'created_at' => $e->created_at->toIso8601String(),
        ];
    }
}
