<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Crm\Application\CrmService;
use App\Modules\Crm\Application\IdentityResolver;
use App\Modules\Crm\Application\LeadScorer;
use App\Modules\Crm\Domain\CrmCompany;
use App\Modules\Crm\Domain\CrmContact;
use App\Modules\Crm\Domain\CrmContactIdentity;
use App\Modules\Crm\Domain\CrmDeal;
use App\Modules\Crm\Domain\CrmPipeline;
use App\Modules\Crm\Domain\CrmTimelineEvent;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class CrmController
{
    public function __construct(
        private readonly CrmService $crm,
        private readonly IdentityResolver $resolver,
        private readonly AuditLog $audit,
    ) {}

    // --- Contacts ---

    public function contacts(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $lifecycle = $request->query('lifecycle');
        $rows = CrmContact::query()->with('company')
            ->where('workspace_id', $ctx->workspace->id)
            ->whereNull('merged_into_id')
            ->when(is_string($lifecycle) && in_array($lifecycle, ['lead', 'prospect', 'customer', 'churned'], true), fn ($query) => $query->where('lifecycle', $lifecycle))
            ->when($q !== '', fn ($query) => $query->where(fn ($sub) => $sub->where('full_name', 'like', '%'.addcslashes($q, '%_').'%')->orWhere('email_normalized', 'like', '%'.addcslashes($q, '%_').'%')))
            ->orderByDesc('score')->orderByDesc('created_at')->limit(200)->get();

        return new JsonResponse(['data' => $rows->map(fn (CrmContact $c): array => $this->contactData($c))->all()]);
    }

    public function storeContact(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:160'],
            'email' => ['sometimes', 'nullable', 'email', 'max:254'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'company_id' => ['sometimes', 'nullable', 'uuid'],
            'brand_id' => ['sometimes', 'nullable', 'uuid'],
            'lifecycle' => ['sometimes', Rule::in(['lead', 'prospect', 'customer', 'churned'])],
            'source' => ['sometimes', 'nullable', 'string', 'max:60'],
            'consent_marketing' => ['sometimes', 'boolean'],
        ]);

        $email = IdentityResolver::normalizeEmail($data['email'] ?? null);
        $phone = IdentityResolver::normalizePhone($data['phone'] ?? null);

        $existing = $this->resolver->resolveExact($ctx->workspace->id, $email, $phone);
        if ($existing !== null) {
            throw new ApiException('crm.duplicate_contact', 'A contact with that email or phone already exists.', 409, ['contact_id' => $existing->id]);
        }

        $contact = CrmContact::query()->create([
            'workspace_id' => $ctx->workspace->id,
            'brand_id' => $data['brand_id'] ?? null,
            'company_id' => $data['company_id'] ?? null,
            'owner_id' => $ctx->user->id,
            'full_name' => trim((string) $data['full_name']),
            'email_normalized' => $email,
            'phone_e164' => $phone,
            'lifecycle' => (string) ($data['lifecycle'] ?? 'lead'),
            'source' => $data['source'] ?? 'manual',
            'consent_marketing' => (bool) ($data['consent_marketing'] ?? false),
        ]);

        if ($email !== null) {
            $this->resolver->linkIdentity($contact, 'email', $email, $contact->full_name);
        }
        if ($phone !== null) {
            $this->resolver->linkIdentity($contact, 'phone', $phone, $contact->full_name);
        }
        $contact = LeadScorer::recompute($contact);
        $this->audit->record('crm.contact_created', $ctx->workspace, $contact, ['source' => $contact->source], $ctx->user);

        return new JsonResponse(['data' => $this->contactData($contact->load('company'))], 201);
    }

    public function showContact(WorkspaceContext $ctx, Workspace $workspace, string $contactId): JsonResponse
    {
        $contact = $this->contact($ctx, $contactId);

        return new JsonResponse(['data' => $this->contactDetail($contact)]);
    }

    public function updateContact(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $contactId): JsonResponse
    {
        $contact = $this->contact($ctx, $contactId);
        $data = $request->validate([
            'full_name' => ['sometimes', 'string', 'max:160'],
            'lifecycle' => ['sometimes', Rule::in(['lead', 'prospect', 'customer', 'churned'])],
            'company_id' => ['sometimes', 'nullable', 'uuid'],
            'owner_id' => ['sometimes', 'nullable', 'uuid'],
            'consent_marketing' => ['sometimes', 'boolean'],
        ]);
        $contact->fill($data)->save();
        $contact = LeadScorer::recompute($contact->refresh());

        return new JsonResponse(['data' => $this->contactData($contact->load('company'))]);
    }

    public function destroyContact(WorkspaceContext $ctx, Workspace $workspace, string $contactId): Response
    {
        $contact = $this->contact($ctx, $contactId);
        $this->audit->record('crm.contact_deleted', $ctx->workspace, $contact, [], $ctx->user);
        $contact->delete();

        return new Response(null, 204);
    }

    public function mergeContact(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $contactId): JsonResponse
    {
        $target = $this->contact($ctx, $contactId);
        $data = $request->validate(['source_contact_id' => ['required', 'uuid']]);
        $source = $this->contact($ctx, (string) $data['source_contact_id']);

        return new JsonResponse(['data' => $this->contactDetail($this->crm->merge($ctx, $target, $source))]);
    }

    public function addTimeline(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $contactId): JsonResponse
    {
        $contact = $this->contact($ctx, $contactId);
        $data = $request->validate([
            'type' => ['required', Rule::in(['note', 'call', 'meeting'])],
            'summary' => ['required', 'string', 'max:1000'],
            'deal_id' => ['sometimes', 'nullable', 'uuid'],
        ]);
        $event = CrmTimelineEvent::query()->create([
            'workspace_id' => $ctx->workspace->id,
            'contact_id' => $contact->id,
            'deal_id' => $data['deal_id'] ?? null,
            'type' => (string) $data['type'],
            'source' => 'manual',
            'summary' => trim((string) $data['summary']),
            'actor_id' => $ctx->user->id,
            'occurred_at' => now(),
        ]);
        LeadScorer::recompute($contact);

        return new JsonResponse(['data' => $this->timelineData($event->load('actor'))], 201);
    }

    public function aiBrief(WorkspaceContext $ctx, Workspace $workspace, string $contactId): JsonResponse
    {
        $contact = $this->contact($ctx, $contactId);

        return new JsonResponse(['data' => $this->crm->redactedBrief($contact)]);
    }

    public function exportContacts(WorkspaceContext $ctx): Response
    {
        $cell = function (string $v): string {
            $v = preg_match('/^[=+\-@\t\r]/', $v) === 1 ? "'".$v : $v;

            return '"'.str_replace('"', '""', $v).'"';
        };
        $csv = implode(',', array_map($cell, ['id', 'full_name', 'email', 'phone', 'lifecycle', 'source', 'score', 'consent_marketing']))."\r\n";
        foreach (CrmContact::query()->where('workspace_id', $ctx->workspace->id)->whereNull('merged_into_id')->orderBy('full_name')->cursor() as $c) {
            $csv .= implode(',', array_map($cell, [
                $c->id, $c->full_name, (string) ($c->email_normalized ?? ''), (string) ($c->phone_e164 ?? ''),
                $c->lifecycle, (string) ($c->source ?? ''), (string) $c->score, $c->consent_marketing ? 'yes' : 'no',
            ]))."\r\n";
        }
        $this->audit->record('crm.contacts_exported', $ctx->workspace, null, [], $ctx->user);

        return new Response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="crm-contacts.csv"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    // --- Companies ---

    public function companies(WorkspaceContext $ctx): JsonResponse
    {
        $rows = CrmCompany::query()->where('workspace_id', $ctx->workspace->id)->orderBy('name')->get();
        $counts = CrmContact::query()->where('workspace_id', $ctx->workspace->id)->whereNull('merged_into_id')->whereNotNull('company_id')
            ->selectRaw('company_id, count(*) as c')->groupBy('company_id')->pluck('c', 'company_id');

        return new JsonResponse(['data' => $rows->map(fn (CrmCompany $co): array => [
            'id' => $co->id, 'name' => $co->name, 'domain' => $co->domain, 'industry' => $co->industry,
            'notes' => $co->notes, 'contact_count' => (int) ($counts[$co->id] ?? 0), 'created_at' => $co->created_at->toIso8601String(),
        ])->all()]);
    }

    public function storeCompany(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'domain' => ['sometimes', 'nullable', 'string', 'max:160'],
            'industry' => ['sometimes', 'nullable', 'string', 'max:80'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        $co = CrmCompany::query()->create(['workspace_id' => $ctx->workspace->id] + $data);

        return new JsonResponse(['data' => [
            'id' => $co->id, 'name' => $co->name, 'domain' => $co->domain, 'industry' => $co->industry,
            'notes' => $co->notes, 'contact_count' => 0, 'created_at' => $co->created_at->toIso8601String(),
        ]], 201);
    }

    public function updateCompany(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $companyId): JsonResponse
    {
        $co = CrmCompany::query()->where('workspace_id', $ctx->workspace->id)->whereKey($companyId)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'domain' => ['sometimes', 'nullable', 'string', 'max:160'],
            'industry' => ['sometimes', 'nullable', 'string', 'max:80'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        $co->fill($data)->save();

        return new JsonResponse(['data' => [
            'id' => $co->id, 'name' => $co->name, 'domain' => $co->domain, 'industry' => $co->industry,
            'notes' => $co->notes, 'contact_count' => CrmContact::query()->where('company_id', $co->id)->whereNull('merged_into_id')->count(),
            'created_at' => $co->created_at->toIso8601String(),
        ]]);
    }

    public function destroyCompany(WorkspaceContext $ctx, Workspace $workspace, string $companyId): Response
    {
        $co = CrmCompany::query()->where('workspace_id', $ctx->workspace->id)->whereKey($companyId)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
        $co->delete();

        return new Response(null, 204);
    }

    // --- Pipelines & Deals ---

    public function pipelines(WorkspaceContext $ctx): JsonResponse
    {
        $this->crm->ensureDefaultPipeline($ctx->workspace->id);
        $rows = CrmPipeline::query()->where('workspace_id', $ctx->workspace->id)->orderByDesc('is_default')->orderBy('name')->get();

        return new JsonResponse(['data' => $rows->map(fn (CrmPipeline $p): array => [
            'id' => $p->id, 'name' => $p->name, 'is_default' => $p->is_default, 'stages' => $p->stages,
        ])->all()]);
    }

    public function storePipeline(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'stages' => ['required', 'array', 'min:2', 'max:12'],
            'stages.*.key' => ['required', 'string', 'max:64'],
            'stages.*.label' => ['required', 'string', 'max:80'],
            'stages.*.won' => ['sometimes', 'boolean'],
            'stages.*.lost' => ['sometimes', 'boolean'],
        ]);
        $pipeline = CrmPipeline::query()->create(['workspace_id' => $ctx->workspace->id, 'name' => trim((string) $data['name']), 'stages' => array_values($data['stages'])]);

        return new JsonResponse(['data' => ['id' => $pipeline->id, 'name' => $pipeline->name, 'is_default' => $pipeline->is_default, 'stages' => $pipeline->stages]], 201);
    }

    public function deals(WorkspaceContext $ctx): JsonResponse
    {
        $rows = CrmDeal::query()->where('workspace_id', $ctx->workspace->id)->orderByDesc('created_at')->limit(200)->get();

        return new JsonResponse(['data' => $rows->map(fn (CrmDeal $d): array => $this->dealData($d))->all()]);
    }

    public function storeDeal(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'pipeline_id' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:160'],
            'stage_key' => ['required', 'string', 'max:64'],
            'contact_id' => ['sometimes', 'nullable', 'uuid'],
            'company_id' => ['sometimes', 'nullable', 'uuid'],
            'amount_minor' => ['sometimes', 'integer', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'expected_close_on' => ['sometimes', 'nullable', 'date'],
        ]);
        CrmPipeline::query()->where('workspace_id', $ctx->workspace->id)->whereKey($data['pipeline_id'])->first()
            ?? throw new ApiException('validation_failed', 'Choose a pipeline from this workspace.', 422);

        $deal = CrmDeal::query()->create([
            'workspace_id' => $ctx->workspace->id,
            'pipeline_id' => $data['pipeline_id'],
            'contact_id' => $data['contact_id'] ?? null,
            'company_id' => $data['company_id'] ?? null,
            'owner_id' => $ctx->user->id,
            'title' => trim((string) $data['title']),
            'stage_key' => (string) $data['stage_key'],
            'amount_minor' => (int) ($data['amount_minor'] ?? 0),
            'currency' => strtoupper((string) ($data['currency'] ?? 'USD')),
            'expected_close_on' => $data['expected_close_on'] ?? null,
        ]);
        if ($deal->contact_id !== null) {
            $contact = CrmContact::query()->where('workspace_id', $ctx->workspace->id)->whereKey($deal->contact_id)->first();
            if ($contact !== null) {
                LeadScorer::recompute($contact);
            }
        }

        return new JsonResponse(['data' => $this->dealData($deal)], 201);
    }

    public function updateDeal(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $dealId): JsonResponse
    {
        $deal = CrmDeal::query()->where('workspace_id', $ctx->workspace->id)->whereKey($dealId)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:160'],
            'stage_key' => ['sometimes', 'string', 'max:64'],
            'amount_minor' => ['sometimes', 'integer', 'min:0'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'status' => ['sometimes', Rule::in(['open', 'won', 'lost'])],
            'expected_close_on' => ['sometimes', 'nullable', 'date'],
        ]);
        if (isset($data['currency'])) {
            $data['currency'] = strtoupper((string) $data['currency']);
        }
        $deal->fill($data)->save();
        if ($deal->contact_id !== null) {
            $contact = CrmContact::query()->where('workspace_id', $ctx->workspace->id)->whereKey($deal->contact_id)->first();
            if ($contact !== null) {
                LeadScorer::recompute($contact);
            }
        }

        return new JsonResponse(['data' => $this->dealData($deal->refresh())]);
    }

    public function destroyDeal(WorkspaceContext $ctx, Workspace $workspace, string $dealId): Response
    {
        $deal = CrmDeal::query()->where('workspace_id', $ctx->workspace->id)->whereKey($dealId)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
        $deal->delete();

        return new Response(null, 204);
    }

    // --- Helpers ---

    private function contact(WorkspaceContext $ctx, string $id): CrmContact
    {
        return CrmContact::query()->where('workspace_id', $ctx->workspace->id)->whereNull('merged_into_id')->whereKey($id)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
    }

    /** @return array<string, mixed> */
    private function contactData(CrmContact $c): array
    {
        return [
            'id' => $c->id, 'full_name' => $c->full_name, 'email' => $c->email_normalized, 'phone' => $c->phone_e164,
            'company_id' => $c->company_id, 'company_name' => $c->company?->name, 'owner_id' => $c->owner_id,
            'brand_id' => $c->brand_id, 'lifecycle' => $c->lifecycle, 'source' => $c->source,
            'score' => $c->score, 'score_factors' => $c->score_factors ?? [], 'consent_marketing' => $c->consent_marketing,
            'attribution' => $c->attribution, 'created_at' => $c->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function contactDetail(CrmContact $c): array
    {
        $c->load('company');
        $identities = CrmContactIdentity::query()->where('contact_id', $c->id)->get()->map(fn (CrmContactIdentity $i): array => [
            'id' => $i->id, 'channel' => $i->channel, 'external_id' => $i->external_id, 'label' => $i->label,
        ])->all();
        $deals = CrmDeal::query()->where('contact_id', $c->id)->orderByDesc('created_at')->get()->map(fn (CrmDeal $d): array => $this->dealData($d))->all();
        $timeline = CrmTimelineEvent::query()->with('actor')->where('contact_id', $c->id)->orderByDesc('occurred_at')->limit(100)->get()->map(fn (CrmTimelineEvent $e): array => $this->timelineData($e))->all();

        return $this->contactData($c) + ['identities' => $identities, 'deals' => $deals, 'timeline' => $timeline];
    }

    /** @return array<string, mixed> */
    private function dealData(CrmDeal $d): array
    {
        return [
            'id' => $d->id, 'pipeline_id' => $d->pipeline_id, 'contact_id' => $d->contact_id, 'company_id' => $d->company_id,
            'title' => $d->title, 'stage_key' => $d->stage_key, 'amount_minor' => $d->amount_minor, 'currency' => $d->currency,
            'status' => $d->status, 'expected_close_on' => $d->expected_close_on?->toDateString(), 'created_at' => $d->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function timelineData(CrmTimelineEvent $e): array
    {
        return [
            'id' => $e->id, 'contact_id' => $e->contact_id, 'deal_id' => $e->deal_id, 'type' => $e->type,
            'source' => $e->source, 'summary' => $e->summary, 'actor_name' => $e->actor?->name, 'occurred_at' => $e->occurred_at->toIso8601String(),
        ];
    }
}
