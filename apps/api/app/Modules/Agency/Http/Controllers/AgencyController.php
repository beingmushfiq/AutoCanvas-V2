<?php

declare(strict_types=1);

namespace App\Modules\Agency\Http\Controllers;

use App\Modules\Agency\Application\ClientWorkspaceService;
use App\Modules\Agency\Application\WhiteLabelService;
use App\Modules\Agency\Domain\WhiteLabelSetting;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Media\Http\Resources\MediaAssetResource;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AgencyController
{
    public function __construct(
        private readonly ClientWorkspaceService $clients,
        private readonly WhiteLabelService $whiteLabel,
        private readonly Entitlements $entitlements,
    ) {}

    public function index(WorkspaceContext $ctx): JsonResponse
    {
        $agency = $ctx->workspace;
        $plan = $this->entitlements->planKey($agency);

        return new JsonResponse(['data' => [
            'clients' => $agency->clients()->orderBy('name')->get()->map(fn (Workspace $c): array => $this->client($c))->all(),
            'allowed' => (int) $this->entitlements->limit($agency, 'client_workspaces'),
            'ai_credits' => ['limit' => (int) $this->entitlements->limit($agency, 'client_ai_credits'), 'allotted' => $this->entitlements->used($agency, 'client_ai_credits')],
            'caps' => $plan === 'client' ? (object) [] : (object) Entitlements::planConfig($plan)['client_caps'],
        ]]);
    }

    public function store(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'timezone' => ['sometimes', 'nullable', 'timezone:all'],
            'limits' => ['required', 'array'],
            'limits.*' => ['integer'],
        ]);
        $client = $this->clients->create($ctx, (string) $data['name'], $this->limits($data['limits']), isset($data['timezone']) ? (string) $data['timezone'] : null);

        return new JsonResponse(['data' => $this->client($client)], 201);
    }

    public function update(Request $request, WorkspaceContext $ctx, Workspace $workspace, Workspace $client): JsonResponse
    {
        $data = $request->validate(['limits' => ['required', 'array'], 'limits.*' => ['integer']]);

        return new JsonResponse(['data' => $this->client($this->clients->updateLimits($ctx, $client, $this->limits($data['limits'])))]);
    }

    public function release(WorkspaceContext $ctx, Workspace $workspace, Workspace $client): JsonResponse
    {
        $this->clients->release($ctx, $client);

        return new JsonResponse(['data' => ['id' => $client->id, 'name' => $client->name, 'released' => true]]);
    }

    public function showWhiteLabel(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->settings($request, $ctx->workspace, $this->whiteLabel->settings($ctx->workspace))]);
    }

    public function updateWhiteLabel(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate([
            'brand_name' => ['sometimes', 'nullable', 'string', 'min:1', 'max:80'],
            'logo_asset_id' => ['sometimes', 'nullable', 'uuid'],
            'accent_color' => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'support_email' => ['sometimes', 'nullable', 'email:rfc', 'max:191'],
        ]);

        /** @var array{brand_name?: string|null, logo_asset_id?: string|null, accent_color?: string|null, support_email?: string|null} $data */
        return new JsonResponse(['data' => $this->settings($request, $ctx->workspace, $this->whiteLabel->update($ctx, $data))]);
    }

    public function setDomain(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $data = $request->validate(['domain' => ['required', 'string', 'max:255']]);

        return new JsonResponse(['data' => $this->settings($request, $ctx->workspace, $this->whiteLabel->setDomain($ctx, (string) $data['domain']))]);
    }

    public function verifyDomain(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->settings($request, $ctx->workspace, $this->whiteLabel->verifyDomain($ctx))]);
    }

    public function removeDomain(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->settings($request, $ctx->workspace, $this->whiteLabel->removeDomain($ctx))]);
    }

    /**
     * @param  array<mixed>  $input
     * @return array<string, int>
     */
    private function limits(array $input): array
    {
        $out = [];
        foreach (Entitlements::ALLOTTED as $key) {
            if (array_key_exists($key, $input) && is_numeric($input[$key])) {
                $out[$key] = (int) $input[$key];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function client(Workspace $c): array
    {
        return ['id' => $c->id, 'name' => $c->name, 'timezone' => $c->timezone, 'created_at' => $c->created_at?->toIso8601String(), 'usage' => $this->clients->usage($c)];
    }

    /** @return array<string, mixed> */
    private function settings(Request $request, Workspace $workspace, WhiteLabelSetting $s): array
    {
        $s->loadMissing('logo.renditions');

        return [
            'entitled' => $this->entitlements->allows($workspace, 'white_label'),
            'brand_name' => $s->brand_name, 'accent_color' => $s->accent_color, 'support_email' => $s->support_email,
            'logo' => $s->logo ? (new MediaAssetResource($s->logo))->resolve($request) : null,
            'domain' => $s->domain === null ? null : [
                'name' => $s->domain, 'status' => $s->domain_status, 'error' => $s->domain_error,
                'record_name' => WhiteLabelService::TXT_PREFIX.'.'.$s->domain, 'record_value' => "autocanvas-verify={$s->domain_token}",
                'checked_at' => $s->domain_checked_at?->toIso8601String(), 'verified_at' => $s->domain_verified_at?->toIso8601String(),
            ],
        ];
    }
}
