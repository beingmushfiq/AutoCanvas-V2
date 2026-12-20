<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Http\Controllers;

use App\Modules\Advertising\Application\AdvertisingAudit;
use App\Modules\Advertising\Application\AdvertisingProviderRegistry;
use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingAudience;
use App\Modules\Advertising\Domain\AdvertisingConversionEvent;
use App\Modules\Advertising\Domain\AdvertisingLead;
use App\Modules\Advertising\Domain\AdvertisingTrackingIntegration;
use App\Modules\Crm\Contracts\CrmSignal;
use App\Modules\Crm\Contracts\CrmSyncPort;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

final class AdvertisingGrowthController extends Controller
{
    public function __construct(
        private readonly CrmSyncPort $crm,
    ) {}

    public function listAudiences(Workspace $workspace): JsonResponse
    {
        $rows = AdvertisingAudience::query()
            ->where('workspace_id', $workspace->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $rows->map(fn (AdvertisingAudience $a): array => $a->toApi())->values()]);
    }

    public function storeAudience(Request $request, Workspace $workspace): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'account_id' => ['nullable', 'uuid'],
            'provider' => ['required', 'string', Rule::in(AdvertisingProviderRegistry::keys())],
            'name' => ['required', 'string', 'min:1', 'max:160'],
            'audience_type' => ['required', 'string', Rule::in(['saved', 'custom', 'lookalike', 'matched', 'exclusion', 'retargeting', 'customer_list'])],
            'consent_basis' => ['nullable', 'string', 'max:300'],
            'lookalike_spec' => ['nullable', 'array'],
        ]);

        if (! empty($data['account_id']) && ! AdvertisingAccount::query()->where('workspace_id', $workspace->id)->where('id', (string) $data['account_id'])->exists()) {
            throw new ApiException('not_found', 'Advertiser account not found in this workspace.', 404);
        }

        if ($data['audience_type'] === 'customer_list' && trim((string) ($data['consent_basis'] ?? '')) === '') {
            throw new ApiException('advertising.consent_basis_required', 'Explicit lawful consent_basis is required for customer_list audiences.', 422);
        }

        // Meta Marketing API v27.0 rejects country/location_spec inside lookalike_spec.
        if ($data['provider'] === 'meta' && is_array($data['lookalike_spec'] ?? null)) {
            $spec = $data['lookalike_spec'];
            if (array_key_exists('country', $spec) || array_key_exists('location_spec', $spec)) {
                throw new ApiException('advertising.meta_v27_lookalike_spec', 'Meta Marketing API v27.0 rejects country and location_spec inside lookalike_spec.', 422);
            }
        }

        /** @var User $actor */
        $actor = $request->user();
        $audience = AdvertisingAudience::query()->create([
            'workspace_id' => $workspace->id,
            'account_id' => $data['account_id'] ?? null,
            'provider' => (string) $data['provider'],
            'name' => (string) $data['name'],
            'audience_type' => (string) $data['audience_type'],
            'consent_basis' => isset($data['consent_basis']) ? trim((string) $data['consent_basis']) : null,
            'status' => 'ready',
            'lookalike_spec' => $data['lookalike_spec'] ?? null,
            'created_by' => $actor->id,
        ]);

        AdvertisingAudit::record($workspace, $actor, 'advertising.audience_created', 'AdvertisingAudience', $audience->id, [
            'provider' => $audience->provider,
            'audience_type' => $audience->audience_type,
        ]);

        return response()->json(['data' => $audience->toApi()], 201);
    }

    public function listTracking(Workspace $workspace): JsonResponse
    {
        $rows = AdvertisingTrackingIntegration::query()
            ->where('workspace_id', $workspace->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $rows->map(fn (AdvertisingTrackingIntegration $t): array => $t->toApi())->values()]);
    }

    public function storeTracking(Request $request, Workspace $workspace): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(AdvertisingProviderRegistry::keys())],
            'integration_type' => ['required', 'string', Rule::in(['meta_pixel_capi', 'google_data_manager', 'tiktok_events_api', 'linkedin_insight_capi'])],
            'external_tag_id' => ['required', 'string', 'max:160'],
            'domain' => ['nullable', 'string', 'max:200'],
            'attribution_window' => ['nullable', 'string', 'max:40'],
            'consent_required' => ['nullable', 'boolean'],
        ]);

        $integration = AdvertisingTrackingIntegration::query()->create([
            'workspace_id' => $workspace->id,
            'provider' => (string) $data['provider'],
            'integration_type' => (string) $data['integration_type'],
            'external_tag_id' => (string) $data['external_tag_id'],
            'domain' => $data['domain'] ?? null,
            'attribution_window' => $data['attribution_window'] ?? '7d_click_1d_view',
            'consent_required' => (bool) ($data['consent_required'] ?? true),
            'status' => 'configured',
        ]);

        /** @var User $actor */
        $actor = $request->user();
        AdvertisingAudit::record($workspace, $actor, 'advertising.tracking_configured', 'AdvertisingTrackingIntegration', $integration->id, [
            'provider' => $integration->provider,
            'integration_type' => $integration->integration_type,
        ]);

        return response()->json(['data' => $integration->toApi()], 201);
    }

    public function recordEvent(Request $request, Workspace $workspace): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(AdvertisingProviderRegistry::keys())],
            'tracking_id' => ['nullable', 'uuid'],
            'event_id' => ['required', 'string', 'max:160'],
            'event_name' => ['required', 'string', 'max:80'],
            'value_minor' => ['nullable', 'integer', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'email' => ['nullable', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40'],
            'consent_granted' => ['nullable', 'boolean'],
        ]);

        $exists = AdvertisingConversionEvent::query()
            ->where('workspace_id', $workspace->id)
            ->where('provider', (string) $data['provider'])
            ->where('event_id', (string) $data['event_id'])
            ->exists();
        if ($exists) {
            throw new ApiException('advertising.duplicate_event', 'A conversion event with this event_id already exists for this provider.', 409);
        }

        $consentGranted = (bool) ($data['consent_granted'] ?? false);
        $emailSha = null;
        $phoneSha = null;

        // Data minimization: hash PII with SHA-256 only when consent is granted; never store raw email/phone.
        if ($consentGranted) {
            if (! empty($data['email']) && is_string($data['email'])) {
                $emailSha = hash('sha256', strtolower(trim($data['email'])));
            }
            if (! empty($data['phone']) && is_string($data['phone'])) {
                $digits = (string) preg_replace('/\D+/', '', $data['phone']);
                if ($digits !== '') {
                    $phoneSha = hash('sha256', $digits);
                }
            }
        }

        $event = AdvertisingConversionEvent::query()->create([
            'workspace_id' => $workspace->id,
            'tracking_id' => $data['tracking_id'] ?? null,
            'provider' => (string) $data['provider'],
            'event_id' => (string) $data['event_id'],
            'event_name' => (string) $data['event_name'],
            'value_minor' => isset($data['value_minor']) ? (int) $data['value_minor'] : null,
            'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            'email_sha256' => $emailSha,
            'phone_sha256' => $phoneSha,
            'consent_granted' => $consentGranted,
            'occurred_at' => now(),
        ]);

        return response()->json(['data' => $event->toApi()], 201);
    }

    public function buildUtm(Request $request, Workspace $workspace): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'base_url' => ['required', 'url', 'max:500'],
            'utm_source' => ['required', 'string', 'max:100'],
            'utm_medium' => ['required', 'string', 'max:100'],
            'utm_campaign' => ['required', 'string', 'max:150'],
            'utm_content' => ['nullable', 'string', 'max:150'],
            'utm_term' => ['nullable', 'string', 'max:150'],
        ]);

        $baseUrl = (string) $data['base_url'];
        $params = array_filter([
            'utm_source' => (string) $data['utm_source'],
            'utm_medium' => (string) $data['utm_medium'],
            'utm_campaign' => (string) $data['utm_campaign'],
            'utm_content' => isset($data['utm_content']) ? (string) $data['utm_content'] : null,
            'utm_term' => isset($data['utm_term']) ? (string) $data['utm_term'] : null,
        ], static fn (?string $v): bool => $v !== null && $v !== '');

        $sep = str_contains($baseUrl, '?') ? '&' : '?';

        return response()->json(['data' => ['url' => $baseUrl.$sep.http_build_query($params)]]);
    }

    public function listLeads(Request $request, Workspace $workspace): JsonResponse
    {
        $query = AdvertisingLead::query()->where('workspace_id', $workspace->id);

        $provider = $request->query('provider');
        if (is_string($provider) && in_array($provider, AdvertisingProviderRegistry::keys(), true)) {
            $query->where('provider', $provider);
        }
        $status = $request->query('status');
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        $rows = $query->orderByDesc('submitted_at')->get();

        return response()->json(['data' => $rows->map(fn (AdvertisingLead $l): array => $l->toApi())->values()]);
    }

    public function updateLead(Request $request, Workspace $workspace, string $leadId): JsonResponse
    {
        $lead = $this->findLead($workspace, $leadId);
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(['new', 'contacted', 'qualified', 'unqualified', 'converted', 'lost', 'archived'])],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if (isset($data['status']) && is_string($data['status'])) {
            $lead->status = $data['status'];
        }
        if (array_key_exists('notes', $data)) {
            $lead->notes = isset($data['notes']) ? (string) $data['notes'] : null;
        }
        $lead->save();

        return response()->json(['data' => $lead->toApi()]);
    }

    public function syncLeadToCrm(Request $request, Workspace $workspace, string $leadId): JsonResponse
    {
        $lead = $this->findLead($workspace, $leadId);

        $contact = $this->crm->upsertFromSignal(new CrmSignal(
            workspaceId: $workspace->id,
            channel: "ads_{$lead->provider}",
            externalId: $lead->external_lead_id,
            fullName: $lead->full_name,
            email: $lead->email,
            phone: $lead->phone,
            source: "advertising_{$lead->provider}",
            summary: "Lead submitted via {$lead->provider}".($lead->form_name !== null ? " ({$lead->form_name})" : ''),
            attribution: ['provider' => $lead->provider, 'campaign_id' => $lead->campaign_id],
        ));

        $lead->crm_contact_id = $contact->id;
        $lead->save();

        /** @var User $actor */
        $actor = $request->user();
        AdvertisingAudit::record($workspace, $actor, 'advertising.lead_synced_crm', 'AdvertisingLead', $lead->id, [
            'crm_contact_id' => $contact->id,
        ]);

        return response()->json(['data' => $lead->toApi()]);
    }

    private function findLead(Workspace $workspace, string $leadId): AdvertisingLead
    {
        $lead = AdvertisingLead::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', $leadId)
            ->first();
        if ($lead === null) {
            throw new ApiException('not_found', 'Advertising lead not found.', 404);
        }

        return $lead;
    }
}
