<?php

declare(strict_types=1);

namespace App\Modules\Website\Http\Controllers;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Media\Application\MediaStorage;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Website\Application\Projects;
use App\Modules\Website\Application\Releases;
use App\Modules\Website\Application\Submissions;
use App\Modules\Website\Application\WebsitePresenter;
use App\Modules\Website\Application\ZipWriter;
use App\Modules\Website\Domain\WebsiteDomain;
use App\Modules\Website\Domain\WebsiteForm;
use App\Modules\Website\Domain\WebsiteFormSubmission;
use App\Modules\Website\Domain\WebsiteMilestone;
use App\Modules\Website\Domain\WebsitePage;
use App\Modules\Website\Domain\WebsitePageRevision;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Domain\WebsiteRedirect;
use App\Modules\Website\Domain\WebsiteRelease;
use App\Modules\Website\Domain\WebsiteReleaseEvent;
use App\Modules\Website\Hosting\SimulatedHosting;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class WebsiteController
{
    public function __construct(
        private readonly Projects $projects,
        private readonly Releases $releases,
        private readonly Submissions $submissions,
        private readonly WebsitePresenter $present,
        private readonly AuditLog $audit,
    ) {}

    // --- Projects ---

    public function index(WorkspaceContext $ctx): JsonResponse
    {
        $projects = WebsiteProject::query()->where('workspace_id', $ctx->workspace->id)->orderByDesc('created_at')->get();

        return new JsonResponse(['data' => $projects->map(fn (WebsiteProject $p): array => $this->present->project($p))->all()]);
    }

    public function store(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'site_type' => ['required', Rule::in((array) config('website.site_types'))],
            'brand_id' => ['sometimes', 'nullable', 'uuid'], 'locale' => ['sometimes', 'string', 'max:10'], 'client_name' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        return new JsonResponse(['data' => $this->present->project($this->projects->create($ctx, $data))], 201);
    }

    public function show(WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $live = $p->live_release_id !== null ? WebsiteRelease::query()->find($p->live_release_id) : null;
        $can = $ctx->can('website.publish');

        return new JsonResponse(['data' => $this->present->project($p) + [
            'pages' => WebsitePage::query()->where('project_id', $p->id)->orderBy('position')->get()->map(fn (WebsitePage $pg): array => $this->present->page($pg, $live))->all(),
            'forms' => WebsiteForm::query()->where('project_id', $p->id)->orderBy('created_at')->get()->map(fn (WebsiteForm $f): array => $this->present->form($f))->all(),
            'redirects' => WebsiteRedirect::query()->where('project_id', $p->id)->orderBy('from_path')->get()->map(fn (WebsiteRedirect $r): array => $this->present->redirect($r))->all(),
            // Domain verification codes are shown only to people who can publish.
            'domains' => $can ? WebsiteDomain::query()->where('project_id', $p->id)->orderByDesc('is_primary')->orderBy('hostname')->get()->map(fn (WebsiteDomain $d): array => $this->present->domain($d, $p))->all() : [],
            'milestones' => WebsiteMilestone::query()->where('project_id', $p->id)->orderBy('position')->get()->map(fn (WebsiteMilestone $m): array => $this->present->milestone($m))->all(),
        ]]);
    }

    public function update(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'], 'site_type' => ['sometimes', Rule::in((array) config('website.site_types'))],
            'brand_id' => ['sometimes', 'nullable', 'uuid'], 'locale' => ['sometimes', 'string', 'max:10'], 'client_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'brief' => ['sometimes', 'array'], 'theme' => ['sometimes', 'array'], 'maintenance_plan' => ['sometimes', Rule::in(['none', 'monthly', 'quarterly'])],
            'next_review_on' => ['sometimes', 'nullable', 'date'],
        ]);

        return new JsonResponse(['data' => $this->present->project($this->projects->update($ctx, $p, $data))]);
    }

    public function destroy(WorkspaceContext $ctx, Workspace $workspace, string $project): Response
    {
        $this->projects->delete($ctx, $this->project($ctx, $project));

        return new Response(null, 204);
    }

    public function plan(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $data = $request->validate(['output_id' => ['required', 'uuid']]);

        return new JsonResponse(['data' => $this->projects->applyPlan($ctx, $p, (string) $data['output_id'])]);
    }

    // --- Pages ---

    public function showPage(WorkspaceContext $ctx, Workspace $workspace, string $project, string $page): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $pg = $this->child(WebsitePage::class, $page, $p);
        $live = $p->live_release_id !== null ? WebsiteRelease::query()->find($p->live_release_id) : null;
        $current = $pg->current_revision_id !== null ? WebsitePageRevision::query()->find($pg->current_revision_id) : null;

        return new JsonResponse(['data' => $this->present->page($pg, $live) + [
            'revision' => $current !== null ? $this->present->revision($current) : null,
            'revisions' => WebsitePageRevision::query()->where('page_id', $pg->id)->orderByDesc('number')->limit(50)->get()->map(fn (WebsitePageRevision $r): array => $this->present->revision($r, false))->all(),
        ]]);
    }

    public function storePage(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);

        return new JsonResponse(['data' => $this->present->page($this->projects->savePage($ctx, $p, null, $this->pageData($request, true)))], 201);
    }

    public function updatePage(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $page): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $pg = $this->child(WebsitePage::class, $page, $p);

        return new JsonResponse(['data' => $this->present->page($this->projects->savePage($ctx, $p, $pg, $this->pageData($request, false)))]);
    }

    public function destroyPage(WorkspaceContext $ctx, Workspace $workspace, string $project, string $page): Response
    {
        $p = $this->project($ctx, $project);
        $this->projects->deletePage($ctx, $this->child(WebsitePage::class, $page, $p));

        return new Response(null, 204);
    }

    public function reorder(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): Response
    {
        $p = $this->project($ctx, $project);
        $data = $request->validate(['page_ids' => ['required', 'array', 'max:200'], 'page_ids.*' => ['uuid']]);
        $this->projects->reorder($p, array_values($data['page_ids']));

        return new Response(null, 204);
    }

    public function submit(WorkspaceContext $ctx, Workspace $workspace, string $project, string $page): JsonResponse
    {
        $p = $this->project($ctx, $project);

        return new JsonResponse(['data' => $this->present->page($this->projects->submit($ctx, $p, $this->child(WebsitePage::class, $page, $p)))]);
    }

    public function review(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $page): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $pg = $this->child(WebsitePage::class, $page, $p);
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'request_changes'])], 'note' => ['sometimes', 'nullable', 'string', 'max:1000']]);

        return new JsonResponse(['data' => $this->present->page($this->projects->review($ctx, $p, $pg, (string) $data['decision'], $data['note'] ?? null))]);
    }

    public function restoreRevision(WorkspaceContext $ctx, Workspace $workspace, string $project, string $page, string $revision): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $pg = $this->child(WebsitePage::class, $page, $p);
        $rev = WebsitePageRevision::query()->where('page_id', $pg->id)->whereKey($revision)->first() ?? throw new ApiException('not_found', 'Not found.', 404);

        return new JsonResponse(['data' => $this->present->page($this->projects->restore($ctx, $p, $pg, $rev))]);
    }

    public function preview(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $page): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $pg = $this->child(WebsitePage::class, $page, $p);
        $revisionId = $request->query('revision');
        $rev = is_string($revisionId) && $revisionId !== '' ? (WebsitePageRevision::query()->where('page_id', $pg->id)->whereKey($revisionId)->first() ?? throw new ApiException('not_found', 'Not found.', 404)) : null;

        return new JsonResponse(['data' => ['html' => $this->releases->preview($p, $pg, $rev)]]);
    }

    public function inspection(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $release = $request->query('source') === 'release';
        $pages = $this->releases->candidate($p, $release);
        $base = $this->releases->liveUrl($p);

        return new JsonResponse(['data' => [
            'source' => $release ? 'release' : 'draft',
            'findings' => $this->releases->inspect($p, $release),
            'sitemap' => array_values(array_map(fn (array $pg): string => ($base !== null ? rtrim($base, '/') : '').($pg['path'] === '/' ? '/' : $pg['path']), array_filter($pages, fn (array $pg): bool => ! ($pg['seo']['noindex'] ?? false)))),
        ]]);
    }

    // --- Redirects, forms, milestones ---

    public function storeRedirect(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);

        return new JsonResponse(['data' => $this->present->redirect($this->projects->saveRedirect($ctx, $p, null, $this->redirectData($request)))], 201);
    }

    public function updateRedirect(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $redirect): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $r = $this->child(WebsiteRedirect::class, $redirect, $p);

        return new JsonResponse(['data' => $this->present->redirect($this->projects->saveRedirect($ctx, $p, $r, $this->redirectData($request)))]);
    }

    public function destroyRedirect(WorkspaceContext $ctx, Workspace $workspace, string $project, string $redirect): Response
    {
        $p = $this->project($ctx, $project);
        $r = $this->child(WebsiteRedirect::class, $redirect, $p);
        $this->audit->record('website.redirect_deleted', $ctx->workspace, $r, ['from' => $r->from_path], $ctx->user);
        $r->delete();

        return new Response(null, 204);
    }

    public function storeForm(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);

        return new JsonResponse(['data' => $this->present->form($this->projects->saveForm($ctx, $p, null, $this->formData($request)))], 201);
    }

    public function updateForm(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $form): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $f = $this->child(WebsiteForm::class, $form, $p);

        return new JsonResponse(['data' => $this->present->form($this->projects->saveForm($ctx, $p, $f, $this->formData($request)))]);
    }

    public function destroyForm(WorkspaceContext $ctx, Workspace $workspace, string $project, string $form): Response
    {
        $p = $this->project($ctx, $project);
        $this->projects->deleteForm($ctx, $this->child(WebsiteForm::class, $form, $p));

        return new Response(null, 204);
    }

    public function storeMilestone(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);

        return new JsonResponse(['data' => $this->present->milestone($this->projects->saveMilestone($ctx, $p, null, $this->milestoneData($request, true)))], 201);
    }

    public function updateMilestone(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $milestone): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $m = $this->child(WebsiteMilestone::class, $milestone, $p);

        return new JsonResponse(['data' => $this->present->milestone($this->projects->saveMilestone($ctx, $p, $m, $this->milestoneData($request, false)))]);
    }

    public function destroyMilestone(WorkspaceContext $ctx, Workspace $workspace, string $project, string $milestone): Response
    {
        $p = $this->project($ctx, $project);
        $this->child(WebsiteMilestone::class, $milestone, $p)->delete();

        return new Response(null, 204);
    }

    // --- Form submissions (website.publish) ---

    public function submissions(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $form): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $f = $this->child(WebsiteForm::class, $form, $p);
        $status = $request->query('status');
        $rows = WebsiteFormSubmission::query()->where('form_id', $f->id)
            ->when(is_string($status) && in_array($status, ['new', 'read', 'spam', 'archived'], true), fn ($q) => $q->where('status', $status), fn ($q) => $q->whereIn('status', ['new', 'read']))
            ->orderByDesc('created_at')->limit(200)->get();

        return new JsonResponse(['data' => $rows->map(fn (WebsiteFormSubmission $s): array => $this->present->submission($s))->all()]);
    }

    public function exportSubmissions(WorkspaceContext $ctx, Workspace $workspace, string $project, string $form): Response
    {
        $p = $this->project($ctx, $project);
        $f = $this->child(WebsiteForm::class, $form, $p);
        $keys = array_column($f->fields, 'key');
        $cell = function (string $v): string {
            // Neutralize spreadsheet formulas in visitor-supplied text.
            $v = preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v;

            return '"'.str_replace('"', '""', $v).'"';
        };
        $csv = implode(',', array_map($cell, ['submitted_at', ...$keys, 'consent', 'status']))."\r\n";
        foreach (WebsiteFormSubmission::query()->where('form_id', $f->id)->where('status', '!=', 'spam')->orderBy('created_at')->cursor() as $s) {
            $csv .= implode(',', array_map($cell, [$s->created_at->toIso8601String(), ...array_map(fn (string $k): string => (string) ($s->data[$k] ?? ''), $keys), $s->consent_given ? 'yes' : 'no', $s->status]))."\r\n";
        }
        $this->audit->record('website.submissions_exported', $ctx->workspace, $f, [], $ctx->user);

        return new Response($csv, 200, ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.str($f->name)->slug().'-submissions.csv"']);
    }

    public function updateSubmission(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $submission): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $s = $this->child(WebsiteFormSubmission::class, $submission, $p);
        $data = $request->validate(['status' => ['required', Rule::in(['new', 'read', 'spam', 'archived'])]]);
        $s->forceFill(['status' => $data['status']])->save();

        return new JsonResponse(['data' => $this->present->submission($s)]);
    }

    public function destroySubmission(WorkspaceContext $ctx, Workspace $workspace, string $project, string $submission): Response
    {
        $p = $this->project($ctx, $project);
        $s = $this->child(WebsiteFormSubmission::class, $submission, $p);
        $this->audit->record('website.submission_deleted', $ctx->workspace, $s, [], $ctx->user);
        $s->delete();

        return new Response(null, 204);
    }

    // --- Hosting, domains, releases, health ---

    public function connectHosting(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $data = $request->validate(['provider' => ['required', Rule::in((array) config('website.providers'))], 'access_token' => ['sometimes', 'nullable', 'string', 'max:2048'], 'site_id' => ['sometimes', 'nullable', 'string', 'max:120']]);

        return new JsonResponse(['data' => $this->present->project($this->releases->connect($ctx, $p, (string) $data['provider'], $data['access_token'] ?? null, $data['site_id'] ?? null))]);
    }

    public function storeDomain(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $data = $request->validate(['hostname' => ['required', 'string', 'max:253']]);

        return new JsonResponse(['data' => $this->present->domain($this->releases->addDomain($ctx, $p, (string) $data['hostname']), $p)], 201);
    }

    public function verifyDomain(WorkspaceContext $ctx, Workspace $workspace, string $project, string $domain): JsonResponse
    {
        $p = $this->project($ctx, $project);

        return new JsonResponse(['data' => $this->present->domain($this->releases->verify($ctx, $p, $this->child(WebsiteDomain::class, $domain, $p)), $p)]);
    }

    public function domainToken(WorkspaceContext $ctx, Workspace $workspace, string $project, string $domain): JsonResponse
    {
        $p = $this->project($ctx, $project);

        return new JsonResponse(['data' => $this->present->domain($this->releases->regenerateToken($this->child(WebsiteDomain::class, $domain, $p)), $p)]);
    }

    public function destroyDomain(WorkspaceContext $ctx, Workspace $workspace, string $project, string $domain): Response
    {
        $p = $this->project($ctx, $project);
        $this->releases->removeDomain($ctx, $p, $this->child(WebsiteDomain::class, $domain, $p));

        return new Response(null, 204);
    }

    public function releaseList(WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);

        return new JsonResponse(['data' => [
            'releases' => WebsiteRelease::query()->where('project_id', $p->id)->orderByDesc('number')->limit(50)->get()->map(fn (WebsiteRelease $r): array => $this->present->release($r, $p->live_release_id))->all(),
            'events' => WebsiteReleaseEvent::query()->where('project_id', $p->id)->orderByDesc('created_at')->limit(50)->get()->map(fn (WebsiteReleaseEvent $e): array => $this->present->event($e))->all(),
        ]]);
    }

    public function storeRelease(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:255']]);
        $release = $this->releases->create($ctx, $p, $data['note'] ?? null);

        return new JsonResponse(['data' => $this->present->release($release, $p->refresh()->live_release_id)], 201);
    }

    public function rollback(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $project, string $release): JsonResponse
    {
        $p = $this->project($ctx, $project);
        $r = $this->child(WebsiteRelease::class, $release, $p);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return new JsonResponse(['data' => $this->present->project($this->releases->rollback($ctx, $p, $r, (string) $data['reason']))]);
    }

    public function health(WorkspaceContext $ctx, Workspace $workspace, string $project): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->project($this->releases->checkHealth($this->project($ctx, $project)))]);
    }

    // --- Public: form submissions and the simulated host ---

    public function submitForm(Request $request, string $form): Response
    {
        $f = WebsiteForm::query()->whereKey($form)->where('status', 'active')->first();
        $project = $f !== null ? WebsiteProject::query()->find($f->project_id) : null;
        if ($f === null || $project === null || $project->live_release_id === null) {
            return $this->html(Submissions::page('Form not available', '<p>This form isn\'t accepting messages.</p>', null, 404), 404);
        }
        $back = $this->releases->liveUrl($project);
        $result = $this->submissions->receive($f, $request->all(), $request->ip());
        if (! $result['ok']) {
            $list = '<ul>'.implode('', array_map(fn (string $e): string => '<li>'.htmlspecialchars($e, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</li>', $result['errors'])).'</ul>';

            return $this->html(Submissions::page('Please check the form', '<p>Your message wasn\'t sent:</p>'.$list.'<p>Go back, fix these and send it again.</p>', $back, 422), 422);
        }

        return $this->html(Submissions::page('Thank you', '<p>'.htmlspecialchars($f->success_message, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</p>', $back, 200), 200);
    }

    public function hosted(MediaStorage $storage, string $slug, ?string $path = null): Response
    {
        $project = WebsiteProject::query()->where('slug', $slug)->where('hosting_provider', 'simulated')->first();
        $release = $project?->live_release_id !== null ? WebsiteRelease::query()->find($project->live_release_id) : null;
        if ($project === null || $release === null) {
            return $this->html(Submissions::page('Site not found', '<p>Nothing is published here.</p>', null, 404), 404);
        }
        static $cache = [];
        $files = $cache[$release->id] ??= ZipWriter::read($storage->read($release->storage_key));
        $path = trim((string) $path, '/');
        if (str_contains($path, '..')) {
            return $this->hostedFile($files['404.html'] ?? '', 'html', 404);
        }
        foreach ([$path === '' ? 'index.html' : $path, "{$path}/index.html"] as $candidate) {
            if (isset($files[$candidate]) && $candidate !== '_redirects') {
                return $this->hostedFile($files[$candidate], pathinfo($candidate, PATHINFO_EXTENSION), 200);
            }
        }
        foreach ($release->redirects as $r) {
            if ($r['from'] === '/'.$path) {
                $to = str_starts_with($r['to'], '/') ? (new SimulatedHosting)->basePath($project).$r['to'] : $r['to'];

                return new Response('', $r['status'], ['Location' => $to]);
            }
        }

        return $this->hostedFile($files['404.html'] ?? '', 'html', 404);
    }

    // --- Helpers ---

    private function hostedFile(string $body, string $ext, int $status): Response
    {
        $type = ['html' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'xml' => 'application/xml', 'txt' => 'text/plain; charset=utf-8',
            'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][$ext] ?? 'application/octet-stream';
        $action = parse_url((string) config('website.public_api_url'));
        $origin = ($action['scheme'] ?? 'http').'://'.($action['host'] ?? '').(isset($action['port']) ? ':'.$action['port'] : '');

        return new Response($body, $status, [
            'Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'self'; form-action {$origin}; base-uri 'none'; frame-ancestors 'none'",
        ]);
    }

    private function html(string $body, int $status): Response
    {
        return new Response($body, $status, ['Content-Type' => 'text/html; charset=utf-8', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'"]);
    }

    private function project(WorkspaceContext $ctx, string $id): WebsiteProject
    {
        return WebsiteProject::query()->where('workspace_id', $ctx->workspace->id)->whereKey($id)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function child(string $class, string $id, WebsiteProject $project): Model
    {
        return $class::query()->where('project_id', $project->id)->whereKey($id)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
    }

    /** @return array<string, mixed> */
    private function pageData(Request $request, bool $creating): array
    {
        $r = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'path' => [$r, 'string', 'max:160'], 'title' => [$r, 'string', 'max:200'], 'in_nav' => ['sometimes', 'boolean'],
            'sections' => ['sometimes', 'array'], 'seo' => ['sometimes', 'array'], 'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
    }

    /** @return array{from_path: string, to: string, status_code?: int} */
    private function redirectData(Request $request): array
    {
        /** @var array{from_path: string, to: string, status_code?: int} */
        return $request->validate(['from_path' => ['required', 'string', 'max:160'], 'to' => ['required', 'string', 'max:500'], 'status_code' => ['sometimes', 'integer', Rule::in([301, 302])]]);
    }

    /** @return array<string, mixed> */
    private function formData(Request $request): array
    {
        return $request->validate([
            'name' => ['sometimes', 'string', 'max:120'], 'fields' => ['sometimes', 'array'], 'consent_text' => ['sometimes', 'nullable', 'string', 'max:600'],
            'success_message' => ['sometimes', 'nullable', 'string', 'max:300'], 'status' => ['sometimes', Rule::in(['active', 'closed'])],
        ]);
    }

    /** @return array<string, mixed> */
    private function milestoneData(Request $request, bool $creating): array
    {
        return $request->validate([
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:160'], 'due_on' => ['sometimes', 'nullable', 'date'], 'status' => ['sometimes', Rule::in(['open', 'done'])],
        ]);
    }
}
