<?php

declare(strict_types=1);

namespace App\Modules\Website\Application;

use App\Modules\Identity\Domain\User;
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

final class WebsitePresenter
{
    /** @var array<string, string|null> */
    private array $names = [];

    public function __construct(private readonly Releases $releases) {}

    /** @return array<string, mixed> */
    public function project(WebsiteProject $p): array
    {
        $live = $p->live_release_id !== null ? WebsiteRelease::query()->find($p->live_release_id) : null;
        $pages = WebsitePage::query()->where('project_id', $p->id);

        return [
            'id' => $p->id, 'name' => $p->name, 'slug' => $p->slug, 'site_type' => $p->site_type, 'locale' => $p->locale, 'client_name' => $p->client_name,
            'brand_id' => $p->brand_id, 'brief' => (object) $p->brief, 'theme' => $p->theme,
            'hosting' => $p->hosting_provider === null ? null : ['provider' => $p->hosting_provider, 'site_id' => $p->hosting_site_id, 'staging_url' => $p->staging_url, 'simulated' => $p->hosting_provider === 'simulated'],
            'live_release' => $live === null ? null : ['id' => $live->id, 'number' => $live->number, 'ready_at' => $live->ready_at?->toIso8601String()],
            'live_url' => $live !== null ? $this->releases->liveUrl($p) : null,
            'health' => ['status' => $p->health_status, 'error' => $p->health_error, 'checked_at' => $p->health_checked_at?->toIso8601String()],
            'maintenance_plan' => $p->maintenance_plan, 'next_review_on' => $p->next_review_on?->toDateString(),
            'counts' => [
                'pages' => (clone $pages)->count(), 'in_review' => (clone $pages)->where('status', 'in_review')->count(),
                'new_submissions' => WebsiteFormSubmission::query()->where('project_id', $p->id)->where('status', 'new')->count(),
            ],
            'created_at' => $p->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function page(WebsitePage $page, ?WebsiteRelease $live = null): array
    {
        return [
            'id' => $page->id, 'path' => $page->path, 'title' => $page->title, 'position' => $page->position, 'in_nav' => $page->in_nav, 'status' => $page->status,
            'review_note' => $page->review_note, 'reviewed_by' => $this->name($page->reviewed_by), 'reviewed_at' => $page->reviewed_at?->toIso8601String(),
            'current_revision_id' => $page->current_revision_id, 'approved_revision_id' => $page->approved_revision_id,
            'unapproved_changes' => $page->current_revision_id !== null && $page->current_revision_id !== $page->approved_revision_id,
            'live' => $live !== null && in_array($page->id, array_column($live->pages, 'page_id'), true),
        ];
    }

    /** @return array<string, mixed> */
    public function revision(WebsitePageRevision $r, bool $content = true): array
    {
        return ['id' => $r->id, 'number' => $r->number, 'title' => $r->title, 'note' => $r->note, 'created_by' => $this->name($r->created_by), 'created_at' => $r->created_at->toIso8601String()]
            + ($content ? ['sections' => $r->sections, 'seo' => $r->seo] : []);
    }

    /** @return array<string, mixed> */
    public function redirect(WebsiteRedirect $r): array
    {
        return ['id' => $r->id, 'from_path' => $r->from_path, 'to' => $r->to, 'status_code' => $r->status_code];
    }

    /** @return array<string, mixed> */
    public function form(WebsiteForm $f): array
    {
        $subs = WebsiteFormSubmission::query()->where('form_id', $f->id);

        return [
            'id' => $f->id, 'name' => $f->name, 'fields' => $f->fields, 'consent_text' => $f->consent_text, 'success_message' => $f->success_message, 'status' => $f->status,
            'submissions' => ['total' => (clone $subs)->where('status', '!=', 'spam')->count(), 'new' => (clone $subs)->where('status', 'new')->count()],
        ];
    }

    /** @return array<string, mixed> */
    public function submission(WebsiteFormSubmission $s): array
    {
        return ['id' => $s->id, 'form_id' => $s->form_id, 'data' => (object) $s->data, 'consent_given' => $s->consent_given, 'consent_text' => $s->consent_text, 'status' => $s->status, 'created_at' => $s->created_at->toIso8601String()];
    }

    /** @return array<string, mixed> */
    public function domain(WebsiteDomain $d, WebsiteProject $p): array
    {
        $pending = $d->verified_at === null;
        $target = $p->hosting_provider === 'netlify' && $p->staging_url !== null ? parse_url($p->staging_url, PHP_URL_HOST) : null;
        $records = [];
        if ($pending) {
            $records[] = ['type' => 'TXT', 'name' => config('website.verification.record_prefix').'.'.$d->hostname, 'value' => config('website.verification.value_prefix').decrypt($d->encrypted_token)];
        }
        if (is_string($target)) {
            $records[] = ['type' => 'CNAME', 'name' => $d->hostname, 'value' => $target];
        }

        return [
            'id' => $d->id, 'hostname' => $d->hostname, 'status' => $d->status, 'is_primary' => $d->is_primary, 'ssl_status' => $d->ssl_status,
            'verified_at' => $d->verified_at?->toIso8601String(), 'token_expires_at' => $pending ? $d->token_expires_at->toIso8601String() : null,
            'last_error' => $d->last_error, 'checked_at' => $d->checked_at?->toIso8601String(), 'records' => $records,
        ];
    }

    /** @return array<string, mixed> */
    public function release(WebsiteRelease $r, ?string $liveId): array
    {
        return [
            'id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'provider' => $r->provider, 'url' => $r->url, 'live' => $r->id === $liveId,
            'checksum_sha256' => $r->checksum_sha256, 'size_bytes' => $r->size_bytes, 'file_count' => count($r->manifest), 'pages' => $r->pages, 'findings' => $r->findings,
            'note' => $r->note, 'error' => $r->error, 'created_by' => $this->name($r->created_by), 'created_at' => $r->created_at->toIso8601String(), 'ready_at' => $r->ready_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function event(WebsiteReleaseEvent $e): array
    {
        return ['id' => $e->id, 'release_id' => $e->release_id, 'type' => $e->type, 'message' => $e->message, 'reason' => $e->reason, 'actor' => $this->name($e->actor_id), 'created_at' => $e->created_at->toIso8601String()];
    }

    /** @return array<string, mixed> */
    public function milestone(WebsiteMilestone $m): array
    {
        return ['id' => $m->id, 'title' => $m->title, 'due_on' => $m->due_on?->toDateString(), 'status' => $m->status, 'done_at' => $m->done_at?->toIso8601String()];
    }

    private function name(?string $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        return $this->names[$userId] ??= User::query()->find($userId)?->name;
    }
}
