<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Modules\Ai\Application\GenerationService;
use App\Modules\Audit\Application\AuditLog;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\WhatsApp\Application\Campaigns;
use App\Modules\WhatsApp\Application\Consent;
use App\Modules\WhatsApp\Application\Providers;
use App\Modules\WhatsApp\Application\Sender;
use App\Modules\WhatsApp\Application\WhatsAppAdmin;
use App\Modules\WhatsApp\Application\WhatsAppPresenter;
use App\Modules\WhatsApp\Application\WhatsAppWebhooks;
use App\Modules\WhatsApp\Domain\WaCampaign;
use App\Modules\WhatsApp\Domain\WaContact;
use App\Modules\WhatsApp\Domain\WaConversation;
use App\Modules\WhatsApp\Domain\WaFlow;
use App\Modules\WhatsApp\Domain\WaFlowRun;
use App\Modules\WhatsApp\Domain\WaInternalNote;
use App\Modules\WhatsApp\Domain\WaMessage;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Modules\WhatsApp\Domain\WaSavedReply;
use App\Modules\WhatsApp\Domain\WaSuppression;
use App\Modules\WhatsApp\Domain\WaTemplate;
use App\Modules\WhatsApp\Notifications\WhatsAppNotification;
use App\Modules\WhatsApp\Providers\WebhookRejected;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class WhatsAppController
{
    public function __construct(
        private readonly WhatsAppAdmin $admin,
        private readonly Consent $consent,
        private readonly Sender $sender,
        private readonly Campaigns $campaigns,
        private readonly WhatsAppPresenter $present,
        private readonly AuditLog $audit,
    ) {}

    // --- Overview and numbers ---

    public function overview(WorkspaceContext $ctx): JsonResponse
    {
        $ws = $ctx->workspace->id;
        $since = now()->subDays(30);
        $out = WaMessage::query()->where('workspace_id', $ws)->where('direction', 'out')->where('occurred_at', '>=', $since);
        $byStatus = (clone $out)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n): int => (int) $n);
        $byCategory = (clone $out)->whereNotIn('status', ['blocked', 'failed'])->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category')->map(fn ($n): int => (int) $n);

        return new JsonResponse(['data' => [
            'numbers' => WaNumber::query()->where('workspace_id', $ws)->where('status', '!=', 'disconnected')->orderBy('created_at')->get()->map(fn (WaNumber $n): array => $this->present->number($n))->all(),
            'provider' => (string) config('whatsapp.provider'),
            'last_30_days' => [
                'received' => WaMessage::query()->where('workspace_id', $ws)->where('direction', 'in')->where('occurred_at', '>=', $since)->count(),
                'sent_by_status' => (object) $byStatus->all(),
                'sent_by_category' => (object) $byCategory->all(),
                'handoffs' => WaFlowRun::query()->where('workspace_id', $ws)->where('status', 'handed_off')->where('updated_at', '>=', $since)->count(),
                'opt_outs' => WaSuppression::query()->where('workspace_id', $ws)->where('reason', 'opt_out')->where('created_at', '>=', $since)->count(),
            ],
            'open_conversations' => WaConversation::query()->where('workspace_id', $ws)->where('status', 'open')->count(),
            'needs_review' => WaConversation::query()->where('workspace_id', $ws)->whereNotNull('review_reason')->count(),
            'policy_version' => (string) config('whatsapp.policy_version'),
        ]]);
    }

    public function connect(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(['meta', 'simulated'])], 'name' => ['required', 'string', 'max:160'],
            'waba_id' => ['sometimes', 'nullable', 'string', 'max:64'], 'phone_number_id' => ['sometimes', 'nullable', 'string', 'max:64'],
            'access_token' => ['sometimes', 'nullable', 'string', 'max:2048'], 'brand_id' => ['sometimes', 'nullable', 'uuid'],
        ]);

        /** @var array{provider: string, name: string, waba_id?: string|null, phone_number_id?: string|null, access_token?: string|null, brand_id?: string|null} $data */
        return new JsonResponse(['data' => $this->present->number($this->admin->connect($ctx, $data))], 201);
    }

    public function disconnect(WorkspaceContext $ctx, Workspace $workspace, string $number): JsonResponse
    {
        $this->admin->disconnect($ctx, $this->find(WaNumber::class, $number, $ctx));

        return new JsonResponse(null, 204);
    }

    // --- Contacts and consent ---

    public function contacts(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $contacts = WaContact::query()->where('workspace_id', $ctx->workspace->id)
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('wa_id', 'like', '%'.preg_replace('/\D/', '', $q).'%')))
            ->orderBy('name')->limit(200)->get();

        return new JsonResponse(['data' => $contacts->map(fn (WaContact $c): array => $this->present->contact($c))->all()]);
    }

    public function storeContact(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate(['wa_id' => ['required', 'string', 'max:20'], 'name' => ['sometimes', 'nullable', 'string', 'max:160'], 'tags' => ['sometimes', 'array', 'max:20'], 'tags.*' => ['string', 'max:40'], 'language' => ['sometimes', 'nullable', 'string', 'max:10']]);
        $waId = preg_replace('/\D/', '', (string) $data['wa_id']) ?? '';
        if (preg_match('/^\d{8,15}$/', $waId) !== 1) {
            throw new ApiException('validation_failed', 'Enter the number in international format, like +44 7700 900123.', 422, ['fields' => ['wa_id' => ['Enter the number with its country code.']]]);
        }
        if (WaContact::query()->where('workspace_id', $ctx->workspace->id)->where('wa_id', $waId)->exists()) {
            throw new ApiException('whatsapp.contact_exists', 'This number is already a contact.', 409, ['fields' => ['wa_id' => ['Already a contact.']]]);
        }
        $contact = WaContact::query()->create(['workspace_id' => $ctx->workspace->id, 'wa_id' => $waId, 'name' => $data['name'] ?? null, 'tags' => array_values(array_unique($data['tags'] ?? [])), 'language' => $data['language'] ?? null]);
        $this->audit->record('whatsapp.contact_added', $ctx->workspace, $contact, [], $ctx->user);

        return new JsonResponse(['data' => $this->present->contact($contact, true)], 201);
    }

    public function showContact(WorkspaceContext $ctx, Workspace $workspace, string $contact): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->contact($this->find(WaContact::class, $contact, $ctx), true)]);
    }

    public function updateContact(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $contact): JsonResponse
    {
        $model = $this->find(WaContact::class, $contact, $ctx);
        $data = $request->validate(['name' => ['sometimes', 'nullable', 'string', 'max:160'], 'tags' => ['sometimes', 'array', 'max:20'], 'tags.*' => ['string', 'max:40'], 'language' => ['sometimes', 'nullable', 'string', 'max:10']]);
        $model->fill($data)->save();

        return new JsonResponse(['data' => $this->present->contact($model, true)]);
    }

    public function recordConsent(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $contact): JsonResponse
    {
        $model = $this->find(WaContact::class, $contact, $ctx);
        $data = $request->validate([
            'purpose' => ['required', 'string'], 'status' => ['required', Rule::in(['granted', 'withdrawn'])], 'method' => ['required', 'string'],
            'source' => ['sometimes', 'nullable', 'string', 'max:255'], 'notice_version' => ['sometimes', 'nullable', 'string', 'max:40'],
            'language' => ['sometimes', 'nullable', 'string', 'max:10'], 'evidence' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        /** @var array{purpose: string, status: string, method: string, source?: string|null, notice_version?: string|null, language?: string|null, evidence?: string|null} $data */
        $this->consent->record($ctx->workspace, $model, $data, $ctx->user->id);

        return new JsonResponse(['data' => $this->present->contact($model, true)], 201);
    }

    public function suppress(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $contact): JsonResponse
    {
        $model = $this->find(WaContact::class, $contact, $ctx);
        $data = $request->validate(['suppressed' => ['required', 'boolean'], 'note' => ['sometimes', 'nullable', 'string', 'max:255']]);
        if ($data['suppressed']) {
            $this->consent->suppress($ctx->workspace, $model, (string) ($data['note'] ?? 'Suppressed by a team member'), $ctx->user->id);
        } else {
            // Lifting needs fresh consent first: a suppression is never undone silently.
            $hasFresh = collect($this->consent->current($model))->contains(fn ($r): bool => $r->status === 'granted');
            if (! $hasFresh) {
                throw new ApiException('whatsapp.needs_consent', 'Record new consent from this person before lifting the suppression.', 409);
            }
            $this->consent->unsuppress($ctx->workspace, $model);
        }

        return new JsonResponse(['data' => $this->present->contact($model, true)]);
    }

    // --- Inbox ---

    public function conversations(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $filter = (string) $request->query('filter', 'open');
        $list = WaConversation::query()->with(['contact', 'number'])->where('workspace_id', $ctx->workspace->id)
            ->when($filter === 'open', fn ($q) => $q->where('status', 'open'))
            ->when($filter === 'mine', fn ($q) => $q->where('assigned_to', $ctx->user->id)->where('status', '!=', 'closed'))
            ->when($filter === 'review', fn ($q) => $q->whereNotNull('review_reason'))
            ->when($filter === 'closed', fn ($q) => $q->where('status', 'closed'))
            ->orderByDesc('last_message_at')->limit(100)->get();

        return new JsonResponse(['data' => $list->map(fn (WaConversation $c): array => $this->present->conversation($c))->all()]);
    }

    public function showConversation(WorkspaceContext $ctx, Workspace $workspace, string $conversation): JsonResponse
    {
        $model = $this->find(WaConversation::class, $conversation, $ctx);
        if ($model->unread > 0) {
            $model->forceFill(['unread' => 0])->save();
        }

        return new JsonResponse(['data' => $this->present->conversation($model, true)]);
    }

    public function startConversation(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate(['contact_id' => ['required', 'uuid'], 'phone_number_id' => ['required', 'uuid']]);
        $contact = $this->find(WaContact::class, (string) $data['contact_id'], $ctx);
        $number = $this->find(WaNumber::class, (string) $data['phone_number_id'], $ctx);
        $conversation = WaConversation::query()->firstOrCreate(['phone_number_id' => $number->id, 'contact_id' => $contact->id], ['workspace_id' => $ctx->workspace->id, 'control' => 'human']);

        return new JsonResponse(['data' => $this->present->conversation($conversation, true)], 201);
    }

    public function send(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $conversation): JsonResponse
    {
        $model = $this->find(WaConversation::class, $conversation, $ctx);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['text', 'template'])], 'body' => ['required_if:kind,text', 'nullable', 'string', 'max:4096'],
            'template_id' => ['required_if:kind,template', 'nullable', 'uuid'], 'variables' => ['sometimes', 'array', 'max:20'], 'variables.*' => ['string', 'max:500'],
        ]);
        $template = $data['kind'] === 'template' ? $this->find(WaTemplate::class, (string) $data['template_id'], $ctx) : null;
        $variables = array_values(array_map('strval', $data['variables'] ?? []));
        if ($template !== null && count($variables) < $template->variable_count) {
            throw new ApiException('validation_failed', 'Fill in every template variable.', 422, ['fields' => ['variables' => ['Fill in every variable.']]]);
        }
        $key = (string) ($request->header('Idempotency-Key') ?: Str::uuid7());
        $this->sender->queue($model, (string) $data['kind'], isset($data['body']) ? (string) $data['body'] : null, $template, $variables, 'agent', $ctx->user->id, "agent:{$model->id}:{$key}");
        // A person replying takes over from automation.
        if ($model->control === 'automation') {
            $model->forceFill(['control' => 'human'])->save();
        }

        return new JsonResponse(['data' => $this->present->conversation($model->refresh(), true)], 201);
    }

    public function updateConversation(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $conversation): JsonResponse
    {
        $model = $this->find(WaConversation::class, $conversation, $ctx);
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'pending', 'closed'])], 'control' => ['sometimes', Rule::in(['human', 'automation'])],
            'assigned_to' => ['sometimes', 'nullable', 'uuid'], 'review_done' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('assigned_to', $data) && $data['assigned_to'] !== null) {
            $member = WorkspaceMembership::query()->with('user')->where('workspace_id', $ctx->workspace->id)->where('user_id', $data['assigned_to'])->first();
            if ($member === null || ! in_array('inbox.moderate', $member->permissionKeys(), true)) {
                throw new ApiException('validation_failed', 'Choose someone who can handle conversations.', 422, ['fields' => ['assigned_to' => ['Choose a teammate.']]]);
            }
            if ($member->user_id !== $ctx->user->id) {
                $member->user->notify(new WhatsAppNotification($ctx->workspace->id, $model->id, "{$ctx->user->name} assigned you a WhatsApp conversation."));
            }
        }
        if (($data['control'] ?? null) === 'automation' && $model->review_reason !== null) {
            throw new ApiException('whatsapp.needs_review', 'Resolve the review note before handing back to automation.', 409);
        }
        $model->fill(array_intersect_key($data, array_flip(['status', 'control', 'assigned_to'])));
        if ($data['review_done'] ?? false) {
            $model->review_reason = null;
        }
        $model->save();
        $this->audit->record('whatsapp.conversation_updated', $ctx->workspace, $model, array_intersect_key($data, array_flip(['status', 'control', 'assigned_to'])), $ctx->user);

        return new JsonResponse(['data' => $this->present->conversation($model, true)]);
    }

    // --- Internal notes, saved replies & AI suggestions (Stage 15) ---

    public function notes(WorkspaceContext $ctx, Workspace $workspace, string $conversation): JsonResponse
    {
        $model = $this->find(WaConversation::class, $conversation, $ctx);
        $notes = WaInternalNote::query()->where('workspace_id', $ctx->workspace->id)->where('conversation_id', $model->id)->with('author')->orderBy('created_at')->get();

        return new JsonResponse(['data' => $notes->map(fn (WaInternalNote $n): array => [
            'id' => $n->id,
            'body' => $n->body,
            'author_name' => $n->author?->name,
            'created_at' => $n->created_at->toIso8601String(),
        ])->all()]);
    }

    public function storeNote(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $conversation): JsonResponse
    {
        $model = $this->find(WaConversation::class, $conversation, $ctx);
        $body = (string) $request->validate(['body' => ['required', 'string', 'min:1', 'max:2000']])['body'];
        $note = WaInternalNote::query()->create([
            'workspace_id' => $ctx->workspace->id,
            'conversation_id' => $model->id,
            'author_id' => $ctx->user->id,
            'body' => $body,
        ]);

        return new JsonResponse(['data' => [
            'id' => $note->id,
            'body' => $note->body,
            'author_name' => $ctx->user->name,
            'created_at' => $note->created_at->toIso8601String(),
        ]], 201);
    }

    public function savedReplies(WorkspaceContext $ctx): JsonResponse
    {
        $rows = WaSavedReply::query()->where('workspace_id', $ctx->workspace->id)->orderBy('title')->get();

        return new JsonResponse(['data' => $rows->map(fn (WaSavedReply $r): array => [
            'id' => $r->id,
            'title' => $r->title,
            'shortcut' => $r->shortcut,
            'body' => $r->body,
            'created_at' => $r->created_at->toIso8601String(),
        ])->all()]);
    }

    public function storeSavedReply(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:1', 'max:100'],
            'shortcut' => ['nullable', 'string', 'max:40'],
            'body' => ['required', 'string', 'min:1', 'max:2000'],
        ]);
        $row = WaSavedReply::query()->create($data + [
            'workspace_id' => $ctx->workspace->id,
            'created_by' => $ctx->user->id,
        ]);

        return new JsonResponse(['data' => [
            'id' => $row->id,
            'title' => $row->title,
            'shortcut' => $row->shortcut,
            'body' => $row->body,
            'created_at' => $row->created_at->toIso8601String(),
        ]], 201);
    }

    public function destroySavedReply(WorkspaceContext $ctx, Workspace $workspace, string $savedReply): Response
    {
        $model = $this->find(WaSavedReply::class, $savedReply, $ctx);
        $model->delete();

        return response()->noContent();
    }

    /** AI reply suggestion grounded in brand voice; customer text stays inside untrusted tags and never sends. */
    public function suggest(Request $request, WorkspaceContext $ctx, GenerationService $generations, Workspace $workspace, string $conversation): JsonResponse
    {
        $model = $this->find(WaConversation::class, $conversation, $ctx);
        $data = $request->validate([
            'provider' => ['required', 'string', 'max:40'],
            'billing_mode' => ['required', Rule::in(['auto', 'managed', 'byok'])],
        ]);
        $brandId = WaNumber::query()->whereKey($model->phone_number_id)->value('brand_id');
        if (! is_string($brandId) || $brandId === '') {
            throw new ApiException('whatsapp.no_brand', 'Assign this WhatsApp number to a brand first so replies use its voice.', 422);
        }
        $latestInbound = WaMessage::query()->where('conversation_id', $model->id)->where('direction', 'in')->latest('occurred_at')->value('body');
        $job = $generations->request($ctx, [
            'task_type' => 'reply',
            'brand_id' => $brandId,
            'instructions' => 'Draft a concise, helpful WhatsApp reply to this customer message.',
            'draft' => (string) ($latestInbound ?? ''),
            'variants' => 2,
            'provider' => (string) $data['provider'],
            'billing_mode' => (string) $data['billing_mode'],
        ], (string) Str::uuid7());

        return new JsonResponse(['data' => ['generation_id' => $job->id]], 202);
    }

    // --- Templates ---

    public function templates(WorkspaceContext $ctx): JsonResponse
    {
        $list = WaTemplate::query()->where('workspace_id', $ctx->workspace->id)->orderBy('name')->get();

        return new JsonResponse(['data' => $list->map(fn (WaTemplate $t): array => $this->present->template($t))->all()]);
    }

    public function storeTemplate(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->template($this->admin->saveTemplate($ctx, null, $this->templateData($request, true)), true)], 201);
    }

    public function showTemplate(WorkspaceContext $ctx, Workspace $workspace, string $template): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->template($this->find(WaTemplate::class, $template, $ctx), true)]);
    }

    public function updateTemplate(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $template): JsonResponse
    {
        $model = $this->find(WaTemplate::class, $template, $ctx);

        return new JsonResponse(['data' => $this->present->template($this->admin->saveTemplate($ctx, $model, $this->templateData($request, false)), true)]);
    }

    public function submitTemplate(WorkspaceContext $ctx, Workspace $workspace, string $template): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->template($this->admin->submitTemplate($ctx, $this->find(WaTemplate::class, $template, $ctx)), true)]);
    }

    // --- Flows ---

    public function flows(WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => WaFlow::query()->where('workspace_id', $ctx->workspace->id)->orderBy('name')->get()->map(fn (WaFlow $f): array => $this->present->flow($f))->all()]);
    }

    public function storeFlow(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->flow($this->admin->saveFlow($ctx, null, $this->flowData($request, true)))], 201);
    }

    public function updateFlow(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $flow): JsonResponse
    {
        $model = $this->find(WaFlow::class, $flow, $ctx);

        return new JsonResponse(['data' => $this->present->flow($this->admin->saveFlow($ctx, $model, $this->flowData($request, false)))]);
    }

    public function flowStatus(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $flow): JsonResponse
    {
        $model = $this->find(WaFlow::class, $flow, $ctx);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'paused'])]]);

        return new JsonResponse(['data' => $this->present->flow($this->admin->setFlowStatus($ctx, $model, (string) $data['status']))]);
    }

    // --- Campaigns ---

    public function campaigns(WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => WaCampaign::query()->where('workspace_id', $ctx->workspace->id)->orderByDesc('created_at')->get()->map(fn (WaCampaign $c): array => $this->present->campaign($c))->all()]);
    }

    public function storeCampaign(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'phone_number_id' => ['required', 'uuid'], 'template_id' => ['required', 'uuid'],
            'audience_tags' => ['sometimes', 'array', 'max:20'], 'audience_tags.*' => ['string', 'max:40'], 'variables' => ['sometimes', 'array', 'max:20'], 'variables.*' => ['string', 'max:500'],
        ]);
        $number = $this->find(WaNumber::class, (string) $data['phone_number_id'], $ctx);
        $template = $this->find(WaTemplate::class, (string) $data['template_id'], $ctx);
        if ($template->account_id !== $number->account_id) {
            throw new ApiException('validation_failed', 'Choose a template from this number\'s account.', 422, ['fields' => ['template_id' => ['Choose a template from the same account.']]]);
        }
        $campaign = WaCampaign::query()->create([
            'workspace_id' => $ctx->workspace->id, 'phone_number_id' => $number->id, 'template_id' => $template->id, 'name' => $data['name'],
            'audience_tags' => array_values($data['audience_tags'] ?? []), 'variables' => array_values(array_map('strval', $data['variables'] ?? [])), 'created_by' => $ctx->user->id,
        ]);
        $this->audit->record('whatsapp.campaign_created', $ctx->workspace, $campaign, [], $ctx->user);

        return new JsonResponse(['data' => $this->present->campaign($campaign) + ['preview' => $this->campaigns->preview($campaign)]], 201);
    }

    public function showCampaign(WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $model = $this->find(WaCampaign::class, $campaign, $ctx);

        return new JsonResponse(['data' => $this->present->campaign($model) + ['preview' => $model->status === 'draft' ? $this->campaigns->preview($model) : null]]);
    }

    public function launchCampaign(WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        return new JsonResponse(['data' => $this->present->campaign($this->campaigns->launch($ctx, $this->find(WaCampaign::class, $campaign, $ctx)))]);
    }

    public function testCampaign(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $campaign): JsonResponse
    {
        $model = $this->find(WaCampaign::class, $campaign, $ctx);
        $data = $request->validate(['contact_id' => ['required', 'uuid']]);
        $message = $this->campaigns->test($ctx, $model, $this->find(WaContact::class, (string) $data['contact_id'], $ctx));

        return new JsonResponse(['data' => $this->present->message($message)], 201);
    }

    // --- Simulated provider and webhooks ---

    public function simulateInbound(Request $request, WorkspaceContext $ctx, Providers $providers): JsonResponse
    {
        if (config('whatsapp.provider') !== 'simulated') {
            throw new ApiException('not_found', 'Not found.', 404);
        }
        $data = $request->validate(['phone_number_id' => ['required', 'uuid'], 'from' => ['required', 'string', 'max:20'], 'name' => ['sometimes', 'nullable', 'string', 'max:160'], 'text' => ['required', 'string', 'max:4096']]);
        $number = $this->find(WaNumber::class, (string) $data['phone_number_id'], $ctx);
        if ($number->account->provider !== 'simulated') {
            throw new ApiException('validation_failed', 'Only simulated numbers can receive simulated messages.', 422);
        }
        $providers->simulated()->inbound($number, preg_replace('/\D/', '', (string) $data['from']) ?? '', (string) ($data['name'] ?? ''), (string) $data['text']);

        return new JsonResponse(['data' => ['received' => true]], 202);
    }

    /** Meta's subscription check: echo the challenge when the verify token matches. */
    public function verifyWebhook(Request $request, string $provider): Response
    {
        $token = (string) config('whatsapp.meta.verify_token');
        if ($provider !== 'meta' || $token === '' || $request->query('hub_mode') !== 'subscribe' || ! hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return new Response('Forbidden', 403);
        }

        return new Response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function webhook(Request $request, WhatsAppWebhooks $webhooks, string $provider): JsonResponse
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower((string) $name)] = (string) ($values[0] ?? '');
        }
        try {
            $result = $webhooks->handle($provider, $request->getContent(), $headers);
        } catch (WebhookRejected) {
            return new JsonResponse(['error' => ['code' => 'whatsapp.webhook_rejected', 'message' => 'The webhook could not be verified.']], 400);
        }

        return new JsonResponse(['received' => true] + $result);
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function find(string $class, string $id, WorkspaceContext $ctx): Model
    {
        return $class::query()->where('workspace_id', $ctx->workspace->id)->whereKey($id)->first()
            ?? throw new ApiException('not_found', 'Not found.', 404);
    }

    /** @return array<string, mixed> */
    private function templateData(Request $request, bool $creating): array
    {
        $r = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'account_id' => [$r, 'uuid'], 'name' => [$r, 'string', 'max:100'], 'language' => [$r, 'string', 'max:10'], 'category' => [$r, 'string'],
            'body' => [$r, 'string', 'min:1', 'max:1024'], 'example' => ['sometimes', 'array', 'max:20'], 'example.*' => ['nullable', 'string', 'max:200'],
        ]);
    }

    /** @return array<string, mixed> */
    private function flowData(Request $request, bool $creating): array
    {
        $r = $creating ? 'required' : 'sometimes';

        return $request->validate([
            'phone_number_id' => [$r, 'uuid'], 'name' => [$r, 'string', 'max:120'], 'keywords' => [$r, 'array', 'max:20'], 'keywords.*' => ['string', 'max:40'],
            'steps' => [$r, 'array', 'max:20'], 'steps.*.type' => ['required', 'string'], 'steps.*.text' => ['nullable', 'string', 'max:1024'], 'steps.*.field' => ['nullable', 'string', 'max:40'],
            'business_hours' => ['sometimes', 'nullable', 'array'],
            'business_hours.start' => ['required_with:business_hours', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'business_hours.end' => ['required_with:business_hours', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'business_hours.timezone' => ['required_with:business_hours', 'timezone:all'],
            'business_hours.days' => ['required_with:business_hours', 'array', 'min:1', 'max:7'],
            'business_hours.days.*' => ['integer', 'min:1', 'max:7'],
        ]);
    }
}
