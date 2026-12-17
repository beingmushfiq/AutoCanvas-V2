<?php

declare(strict_types=1);

namespace App\Modules\Website\Application;

use App\Modules\Ai\Domain\AiGenerationJob;
use App\Modules\Ai\Domain\AiGenerationOutput;
use App\Modules\Audit\Application\AuditLog;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Website\Domain\WebsiteForm;
use App\Modules\Website\Domain\WebsiteFormSubmission;
use App\Modules\Website\Domain\WebsiteMilestone;
use App\Modules\Website\Domain\WebsitePage;
use App\Modules\Website\Domain\WebsitePageRevision;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Domain\WebsiteRedirect;
use App\Modules\Website\Domain\WebsiteRelease;
use App\Modules\Website\Notifications\WebsiteNotification;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Projects, briefs, pages with immutable revisions and approval, redirects, forms, milestones and
 * the AI plan import (WEBSITE_STUDIO.md §2–§3).
 */
final class Projects
{
    public const BRIEF_FIELDS = ['business' => 1000, 'audience' => 1000, 'goals' => 1000, 'offer' => 1000, 'tone' => 300, 'call_to_action' => 200, 'notes' => 2000];

    public function __construct(private readonly AuditLog $audit) {}

    // --- Projects ---

    /** @param array<string, mixed> $data */
    public function create(WorkspaceContext $ctx, array $data): WebsiteProject
    {
        $this->checkBrand($ctx, $data['brand_id'] ?? null);
        $base = Str::limit(Str::slug((string) $data['name']), 40, '') ?: 'site';
        $project = WebsiteProject::query()->create([
            'workspace_id' => $ctx->workspace->id, 'brand_id' => $data['brand_id'] ?? null, 'name' => $data['name'],
            'slug' => $base.'-'.Str::lower(Str::random(6)), 'site_type' => $data['site_type'], 'locale' => $data['locale'] ?? 'en',
            'client_name' => $data['client_name'] ?? null, 'brief' => [], 'theme' => (array) config('website.default_theme'), 'created_by' => $ctx->user->id,
        ]);
        $this->audit->record('website.project_created', $ctx->workspace, $project, [], $ctx->user);

        return $project;
    }

    /** @param array<string, mixed> $data */
    public function update(WorkspaceContext $ctx, WebsiteProject $project, array $data): WebsiteProject
    {
        if (array_key_exists('brand_id', $data)) {
            $this->checkBrand($ctx, $data['brand_id']);
        }
        if (isset($data['brief'])) {
            $data['brief'] = self::brief((array) $data['brief']);
        }
        if (isset($data['theme'])) {
            $data['theme'] = Sections::theme((array) $data['theme']);
        }
        $project->fill(array_intersect_key($data, array_flip(['name', 'brand_id', 'site_type', 'locale', 'client_name', 'brief', 'theme', 'maintenance_plan', 'next_review_on'])))->save();
        $this->audit->record('website.project_updated', $ctx->workspace, $project, ['fields' => array_keys($data)], $ctx->user);

        return $project;
    }

    public function delete(WorkspaceContext $ctx, WebsiteProject $project): void
    {
        $this->audit->record('website.project_deleted', $ctx->workspace, $project, ['name' => $project->name], $ctx->user);
        $project->delete();
    }

    /**
     * @param  array<mixed>  $brief
     * @return array<string, mixed>
     */
    public static function brief(array $brief): array
    {
        $out = [];
        $errors = [];
        foreach (self::BRIEF_FIELDS as $key => $max) {
            $value = Sections::text($brief[$key] ?? '', $max + 1);
            if (mb_strlen($value) > $max) {
                $errors["brief.{$key}"] = ["Keep this under {$max} characters."];
            }
            $out[$key] = mb_substr($value, 0, $max);
        }
        $pages = array_values(array_filter(array_map(fn ($p): string => Sections::text($p, 60), is_array($brief['pages'] ?? null) ? $brief['pages'] : []), fn (string $p): bool => $p !== ''));
        if (count($pages) > 20) {
            $errors['brief.pages'] = ['List at most 20 pages.'];
        }
        $out['pages'] = array_slice($pages, 0, 20);
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'The brief has problems to fix.', 422, ['fields' => $errors]);
        }

        return $out;
    }

    // --- Pages and revisions ---

    /** @param array<string, mixed> $data */
    public function savePage(WorkspaceContext $ctx, WebsiteProject $project, ?WebsitePage $page, array $data): WebsitePage
    {
        $path = isset($data['path']) ? strtolower(trim((string) $data['path'])) : null;
        if ($page === null && ($path === null || ! isset($data['title']))) {
            throw new ApiException('validation_failed', 'Give the page a title and path.', 422, ['fields' => ['path' => ['Required.']]]);
        }
        if ($path !== null) {
            if (! Sections::isPath($path)) {
                throw new ApiException('validation_failed', 'Use a path like /about or /services/design.', 422, ['fields' => ['path' => ['Use lowercase words joined by hyphens, like /about-us.']]]);
            }
            $pageId = $page?->id;
            $taken = WebsitePage::query()->where('project_id', $project->id)->where('path', $path)->when($pageId !== null, fn ($q) => $q->whereKeyNot($pageId))->exists();
            if ($taken) {
                throw new ApiException('validation_failed', 'Another page uses this path.', 422, ['fields' => ['path' => ['Another page uses this path.']]]);
            }
        }
        if ($page === null && WebsitePage::query()->where('project_id', $project->id)->count() >= (int) config('website.limits.pages')) {
            throw new ApiException('website.page_limit', 'This site has reached the page limit.', 409);
        }
        $current = $page?->current_revision_id !== null ? WebsitePageRevision::query()->find($page->current_revision_id) : null;
        $title = isset($data['title']) ? Sections::text($data['title'], 121) : ($current->title ?? $page->title ?? '');
        if ($title === '' || mb_strlen($title) > 120) {
            throw new ApiException('validation_failed', 'Give the page a title under 120 characters.', 422, ['fields' => ['title' => ['Add a title under 120 characters.']]]);
        }
        $sections = isset($data['sections']) ? Sections::normalize((array) $data['sections'], $ctx->workspace->id, $project->id) : ($current->sections ?? []);
        $seo = isset($data['seo']) ? Sections::seo((array) $data['seo'], $ctx->workspace->id) : ($current->seo ?? Sections::seo([], $ctx->workspace->id));

        return DB::transaction(function () use ($ctx, $project, $page, $data, $path, $current, $title, $sections, $seo): WebsitePage {
            $new = $page === null;
            $page ??= new WebsitePage(['workspace_id' => $ctx->workspace->id, 'project_id' => $project->id, 'position' => (int) WebsitePage::query()->where('project_id', $project->id)->max('position') + 1]);
            $oldPath = $page->path;
            if ($path !== null) {
                $page->path = $path;
            }
            if (array_key_exists('in_nav', $data)) {
                $page->in_nav = (bool) $data['in_nav'];
            }
            $page->title = $title;
            // Compare ignoring key order: MySQL returns JSON objects with their keys reordered.
            $changed = $current === null || $current->title !== $title || ! self::same($current->sections, $sections) || ! self::same($current->seo, $seo);
            $page->save();
            if ($changed) {
                $revision = WebsitePageRevision::query()->create([
                    'workspace_id' => $ctx->workspace->id, 'page_id' => $page->id, 'number' => (int) ($current->number ?? 0) + 1,
                    'title' => $title, 'sections' => $sections, 'seo' => $seo, 'note' => isset($data['note']) ? Sections::text($data['note'], 255) : null, 'created_by' => $ctx->user->id,
                ]);
                $page->forceFill(['current_revision_id' => $revision->id, 'status' => 'draft'])->save();
            }
            // Keep old links working when a published page moves.
            if (! $new && $path !== null && $oldPath !== $path && $this->isLive($project, $page->id)
                && ! WebsiteRedirect::query()->where('project_id', $project->id)->where('from_path', $oldPath)->exists()) {
                WebsiteRedirect::query()->create(['workspace_id' => $ctx->workspace->id, 'project_id' => $project->id, 'from_path' => $oldPath, 'to' => $path, 'status_code' => 301]);
            }
            $this->audit->record($new ? 'website.page_created' : 'website.page_updated', $ctx->workspace, $page, ['revision' => $changed], $ctx->user);

            return $page;
        });
    }

    public function deletePage(WorkspaceContext $ctx, WebsitePage $page): void
    {
        $this->audit->record('website.page_deleted', $ctx->workspace, $page, ['path' => $page->path], $ctx->user);
        $page->delete();
    }

    /** @param list<string> $ids */
    public function reorder(WebsiteProject $project, array $ids): void
    {
        $pages = WebsitePage::query()->where('project_id', $project->id)->get()->keyBy('id');
        foreach (array_values(array_unique($ids)) as $i => $id) {
            $pages->get($id)?->forceFill(['position' => $i + 1])->save();
        }
    }

    public function submit(WorkspaceContext $ctx, WebsiteProject $project, WebsitePage $page): WebsitePage
    {
        if ($page->current_revision_id === null || $page->current_revision_id === $page->approved_revision_id) {
            throw new ApiException('website.nothing_to_review', 'There are no changes to review.', 409);
        }
        $page->forceFill(['status' => 'in_review', 'review_note' => null])->save();
        $this->audit->record('website.page_submitted', $ctx->workspace, $page, [], $ctx->user);
        WebsiteNotification::members($ctx->workspace->id, 'website.publish', $project->id, "\"{$page->title}\" on {$project->name} is ready for review.", 'pages', $ctx->user->id);

        return $page;
    }

    public function review(WorkspaceContext $ctx, WebsiteProject $project, WebsitePage $page, string $decision, ?string $note): WebsitePage
    {
        if ($page->current_revision_id === null || $page->current_revision_id === $page->approved_revision_id) {
            throw new ApiException('website.nothing_to_review', 'There are no changes to review.', 409);
        }
        if ($decision === 'request_changes' && ($note === null || trim($note) === '')) {
            throw new ApiException('validation_failed', 'Say what needs changing.', 422, ['fields' => ['note' => ['Say what needs changing.']]]);
        }
        $approve = $decision === 'approve';
        $page->forceFill([
            'status' => $approve ? 'approved' : 'changes_requested', 'approved_revision_id' => $approve ? $page->current_revision_id : $page->approved_revision_id,
            'review_note' => $note !== null ? Sections::text($note, 1000) : null, 'reviewed_by' => $ctx->user->id, 'reviewed_at' => now(),
        ])->save();
        $this->audit->record($approve ? 'website.page_approved' : 'website.page_changes_requested', $ctx->workspace, $page, ['revision_id' => $page->current_revision_id], $ctx->user);
        $author = WebsitePageRevision::query()->find($page->current_revision_id)?->created_by;
        if ($author !== null && $author !== $ctx->user->id) {
            $message = $approve ? "\"{$page->title}\" was approved." : "Changes were requested on \"{$page->title}\": ".Str::limit((string) $note, 140);
            WebsiteNotification::members($ctx->workspace->id, 'website.edit', $project->id, $message, 'pages');
        }

        return $page;
    }

    public function restore(WorkspaceContext $ctx, WebsiteProject $project, WebsitePage $page, WebsitePageRevision $revision): WebsitePage
    {
        return $this->savePage($ctx, $project, $page, ['title' => $revision->title, 'sections' => $revision->sections, 'seo' => $revision->seo, 'note' => "Restored from revision {$revision->number}"]);
    }

    // --- Redirects, forms and milestones ---

    /** @param array{from_path: string, to: string, status_code?: int} $data */
    public function saveRedirect(WorkspaceContext $ctx, WebsiteProject $project, ?WebsiteRedirect $redirect, array $data): WebsiteRedirect
    {
        $from = strtolower(rtrim(trim($data['from_path']), '/')) ?: '/';
        $to = trim($data['to']);
        $errors = [];
        if ($from === '/' || preg_match('#^(/[a-z0-9\-._~%]+)+$#', $from) !== 1) {
            $errors['from_path'] = ['Use an old path like /old-page.'];
        }
        $link = Sections::link($to);
        if ($link === null || str_starts_with($to, '#') || str_starts_with($to, 'mailto:') || str_starts_with($to, 'tel:')) {
            $errors['to'] = ['Use a page path like /new-page or a full https:// address.'];
        }
        if ($to === $from) {
            $errors['to'] = ['A redirect can\'t point to itself.'];
        }
        $redirectId = $redirect?->id;
        $taken = WebsiteRedirect::query()->where('project_id', $project->id)->where('from_path', $from)->when($redirectId !== null, fn ($q) => $q->whereKeyNot($redirectId))->exists();
        if ($taken) {
            $errors['from_path'] = ['There\'s already a redirect from this path.'];
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'The redirect has problems to fix.', 422, ['fields' => $errors]);
        }
        $redirect ??= new WebsiteRedirect(['workspace_id' => $ctx->workspace->id, 'project_id' => $project->id]);
        $redirect->fill(['from_path' => $from, 'to' => $to, 'status_code' => $data['status_code'] ?? 301])->save();
        $this->audit->record('website.redirect_saved', $ctx->workspace, $redirect, ['from' => $from, 'to' => $to], $ctx->user);

        return $redirect;
    }

    /** @param array<string, mixed> $data */
    public function saveForm(WorkspaceContext $ctx, WebsiteProject $project, ?WebsiteForm $form, array $data): WebsiteForm
    {
        $form ??= new WebsiteForm(['workspace_id' => $ctx->workspace->id, 'project_id' => $project->id]);
        if (isset($data['fields'])) {
            $form->fields = Sections::formFields((array) $data['fields']);
        }
        foreach (['name' => 120, 'success_message' => 300, 'consent_text' => 600] as $key => $max) {
            if (array_key_exists($key, $data)) {
                $value = Sections::text($data[$key] ?? '', $max);
                $form->{$key} = $key === 'consent_text' && $value === '' ? null : $value;
            }
        }
        if (isset($data['status'])) {
            $form->status = (string) $data['status'];
        }
        if (trim((string) $form->name) === '') {
            throw new ApiException('validation_failed', 'Name the form.', 422, ['fields' => ['name' => ['Name the form.']]]);
        }
        if (! isset($form->fields)) {
            throw new ApiException('validation_failed', 'Add at least one field.', 422, ['fields' => ['fields' => ['Add at least one field.']]]);
        }
        $form->success_message = trim((string) $form->success_message) !== '' ? $form->success_message : 'Thanks, your message was sent.';
        $new = ! $form->exists;
        $form->save();
        $this->audit->record($new ? 'website.form_created' : 'website.form_updated', $ctx->workspace, $form, [], $ctx->user);

        return $form;
    }

    public function deleteForm(WorkspaceContext $ctx, WebsiteForm $form): void
    {
        if (WebsiteFormSubmission::query()->where('form_id', $form->id)->exists()) {
            throw new ApiException('website.form_has_submissions', 'This form has submissions. Close it instead, or delete its submissions first.', 409);
        }
        $this->audit->record('website.form_deleted', $ctx->workspace, $form, ['name' => $form->name], $ctx->user);
        $form->delete();
    }

    /** @param array<string, mixed> $data */
    public function saveMilestone(WorkspaceContext $ctx, WebsiteProject $project, ?WebsiteMilestone $milestone, array $data): WebsiteMilestone
    {
        $milestone ??= new WebsiteMilestone(['workspace_id' => $ctx->workspace->id, 'project_id' => $project->id, 'position' => (int) WebsiteMilestone::query()->where('project_id', $project->id)->max('position') + 1]);
        $milestone->fill(array_intersect_key($data, array_flip(['title', 'due_on'])));
        if (isset($data['status'])) {
            $milestone->status = (string) $data['status'];
            $milestone->done_at = $data['status'] === 'done' ? ($milestone->done_at ?? now()) : null;
        }
        $milestone->save();

        return $milestone;
    }

    // --- AI plan ---

    /**
     * Turns an AI site plan into draft pages (D-155). Only valid sections are kept; existing paths are
     * never overwritten; every page needs review before it can be published.
     *
     * @return array{created: list<string>, skipped: list<string>}
     */
    public function applyPlan(WorkspaceContext $ctx, WebsiteProject $project, string $outputId): array
    {
        $output = AiGenerationOutput::query()->whereKey($outputId)->first();
        $job = $output !== null ? AiGenerationJob::query()->where('workspace_id', $ctx->workspace->id)->whereKey($output->ai_generation_job_id)->first() : null;
        if ($output === null || $job === null) {
            throw new ApiException('not_found', 'Not found.', 404);
        }
        if ($job->task_type !== 'site_plan' || $job->status !== 'completed') {
            throw new ApiException('website.plan_invalid', 'Use a completed site plan from the AI planner.', 422);
        }
        $plan = self::parsePlan($output->text);
        if ($plan === []) {
            throw new ApiException('website.plan_unreadable', 'The AI\'s answer wasn\'t a site plan AutoCanvas can read. Try generating it again.', 422);
        }
        $created = [];
        $skipped = [];
        $paths = array_column($plan, 'path');
        foreach ($plan as $p) {
            if (WebsitePage::query()->where('project_id', $project->id)->where('path', $p['path'])->exists()) {
                $skipped[] = $p['path'];

                continue;
            }
            $sections = [];
            $target = in_array('/contact', $paths, true) ? '/contact' : '/';
            foreach ($p['sections'] as $s) {
                // Links come from the site's own pages, never from the model's text.
                unset($s['cta_href'], $s['button_href'], $s['image_id'], $s['form_id']);
                if ($s['type'] === 'hero' && ($s['cta_label'] ?? '') !== '') {
                    $s['cta_href'] = $target;
                }
                if ($s['type'] === 'cta') {
                    $s['button_href'] = $target;
                }
                try {
                    $sections[] = Sections::normalize([$s], $ctx->workspace->id, $project->id)[0];
                } catch (ApiException) {
                    // Drop sections the planner got wrong rather than failing the whole plan.
                }
            }
            try {
                $this->savePage($ctx, $project, null, ['path' => $p['path'], 'title' => $p['title'], 'sections' => $sections,
                    'seo' => ['title' => $p['seo_title'], 'description' => $p['seo_description']], 'note' => 'Drafted with AI from the brief. Check every fact before review.']);
                $created[] = $p['path'];
            } catch (ApiException) {
                $skipped[] = $p['path'];
            }
        }
        $this->audit->record('website.plan_applied', $ctx->workspace, $project, ['output_id' => $outputId, 'created' => count($created)], $ctx->user);

        return ['created' => $created, 'skipped' => $skipped];
    }

    /** @return list<array{path: string, title: string, seo_title: string, seo_description: string, sections: list<array<string, mixed>>}> */
    public static function parsePlan(string $text): array
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false) {
            return [];
        }
        try {
            $json = json_decode(substr($text, $start, $end - $start + 1), true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return [];
        }
        $out = [];
        foreach (array_slice(is_array($json['pages'] ?? null) ? $json['pages'] : [], 0, 12) as $page) {
            if (! is_array($page)) {
                continue;
            }
            $path = strtolower(trim((string) (is_scalar($page['path'] ?? null) ? $page['path'] : '')));
            $title = Sections::text($page['title'] ?? '', 120);
            if (! Sections::isPath($path) || $title === '' || in_array($path, array_column($out, 'path'), true)) {
                continue;
            }
            $sections = array_values(array_filter(is_array($page['sections'] ?? null) ? $page['sections'] : [], fn ($s): bool => is_array($s) && in_array($s['type'] ?? null, ['hero', 'text', 'features', 'faq', 'cta'], true)));
            $out[] = ['path' => $path, 'title' => $title, 'seo_title' => Sections::text($page['seo_title'] ?? '', 120), 'seo_description' => Sections::text($page['seo_description'] ?? '', 300), 'sections' => array_slice($sections, 0, 12)];
        }

        return $out;
    }

    // --- Helpers ---

    /** Equal content regardless of the order of object keys. */
    private static function same(mixed $a, mixed $b): bool
    {
        $canon = function (mixed $v) use (&$canon): mixed {
            if (! is_array($v)) {
                return $v;
            }
            $v = array_map($canon, $v);
            if (! array_is_list($v)) {
                ksort($v);
            }

            return $v;
        };

        return $canon($a) === $canon($b);
    }

    private function isLive(WebsiteProject $project, string $pageId): bool
    {
        $release = $project->live_release_id !== null ? WebsiteRelease::query()->find($project->live_release_id) : null;

        return $release !== null && in_array($pageId, array_column($release->pages, 'page_id'), true);
    }

    private function checkBrand(WorkspaceContext $ctx, mixed $brandId): void
    {
        if ($brandId !== null && ! Brand::query()->where('workspace_id', $ctx->workspace->id)->whereKey($brandId)->exists()) {
            throw new ApiException('validation_failed', 'Choose a brand from this workspace.', 422, ['fields' => ['brand_id' => ['Choose a brand from this workspace.']]]);
        }
    }
}
