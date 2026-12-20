<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Http\Controllers;

use App\Modules\Advertising\Application\AdvertisingOAuthService;
use App\Modules\Advertising\Application\AdvertisingProviderRegistry;
use App\Modules\Advertising\Application\CampaignManagementService;
use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingCampaign;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

final class AdvertisingCampaignController extends Controller
{
    public function __construct(
        private readonly AdvertisingOAuthService $oauth,
        private readonly CampaignManagementService $campaigns,
    ) {}

    public function oauthCallback(Request $request, string $provider): RedirectResponse
    {
        if (! in_array($provider, AdvertisingProviderRegistry::keys(), true)) {
            throw new ApiException('advertising.unknown_provider', 'Unknown advertising provider.', 400);
        }

        $webUrl = rtrim((string) config('app.web_url', 'http://localhost:5173'), '/');
        if ($request->filled('error')) {
            return redirect()->away("{$webUrl}/advertising?oauth_error=".urlencode((string) $request->query('error')));
        }

        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');
        if ($state === '' || $code === '') {
            throw new ApiException('advertising.invalid_oauth_state', 'Missing OAuth state or authorization code.', 400);
        }

        $result = $this->oauth->handleCallback($provider, $state, $code);

        return redirect()->away("{$webUrl}/advertising/{$provider}?connected={$result['accounts_connected']}");
    }

    public function syncAccount(Request $request, Workspace $workspace, string $accountId): JsonResponse
    {
        $account = AdvertisingAccount::query()
            ->with('connection')
            ->where('workspace_id', $workspace->id)
            ->where('id', $accountId)
            ->first();
        if ($account === null) {
            throw new ApiException('not_found', 'Advertiser account not found.', 404);
        }

        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->campaigns->syncAccount($workspace, $actor, $account)]);
    }

    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        $query = AdvertisingCampaign::query()->where('workspace_id', $workspace->id);

        $provider = $request->query('provider');
        if (is_string($provider) && in_array($provider, AdvertisingProviderRegistry::keys(), true)) {
            $query->where('provider', $provider);
        }
        $accountId = $request->query('account_id');
        if (is_string($accountId) && $accountId !== '') {
            $query->where('account_id', $accountId);
        }
        $status = $request->query('status');
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        $rows = $query->orderByDesc('created_at')->get();

        return response()->json(['data' => $rows->map(fn (AdvertisingCampaign $c): array => $c->toApi())->values()]);
    }

    public function store(Request $request, Workspace $workspace): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'account_id' => ['required', 'uuid'],
            'brand_id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'min:1', 'max:200'],
            'campaign_type' => ['required', 'string', 'max:64'],
            'objective' => ['required', 'string', 'max:64'],
            'daily_budget_minor' => ['nullable', 'integer', 'min:0'],
            'lifetime_budget_minor' => ['nullable', 'integer', 'min:0'],
            'special_ad_categories' => ['nullable', 'array'],
            'special_ad_categories.*' => ['string', Rule::in(['CREDIT', 'EMPLOYMENT', 'HOUSING', 'ISSUES_ELECTIONS_POLITICS', 'NONE'])],
            'start_at' => ['nullable', 'date'],
            'end_at' => ['nullable', 'date'],
            'native_metadata' => ['nullable', 'array'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $idempotencyKey = $request->header('Idempotency-Key');
        $campaign = $this->campaigns->createDraft($workspace, $actor, $data, is_string($idempotencyKey) ? $idempotencyKey : null);

        return response()->json(['data' => $campaign->toApi()], 201);
    }

    public function show(Workspace $workspace, string $campaignId): JsonResponse
    {
        $campaign = $this->findCampaign($workspace, $campaignId);
        $campaign->load(['adSets', 'adGroups', 'assetGroups', 'campaignGroup']);

        return response()->json(['data' => $campaign->toDetailApi()]);
    }

    public function update(Request $request, Workspace $workspace, string $campaignId): JsonResponse
    {
        $campaign = $this->findCampaign($workspace, $campaignId);

        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:1', 'max:200'],
            'daily_budget_minor' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'lifetime_budget_minor' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'special_ad_categories' => ['sometimes', 'array'],
            'native_metadata' => ['sometimes', 'array'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->campaigns->update($workspace, $actor, $campaign, $data)->toApi()]);
    }

    public function validateCampaign(Workspace $workspace, string $campaignId): JsonResponse
    {
        $campaign = $this->findCampaign($workspace, $campaignId);
        $campaign->load('account.connection');

        return response()->json(['data' => $this->campaigns->validate($campaign)]);
    }

    public function publish(Request $request, Workspace $workspace, string $campaignId): JsonResponse
    {
        $campaign = $this->findCampaign($workspace, $campaignId);
        $campaign->load('account.connection');

        /** @var array{confirm_launch: bool} $data */
        $data = $request->validate(['confirm_launch' => ['required', 'boolean']]);

        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->campaigns->publish($workspace, $actor, $campaign, (bool) $data['confirm_launch'])->toApi()]);
    }

    public function pause(Request $request, Workspace $workspace, string $campaignId): JsonResponse
    {
        $campaign = $this->findCampaign($workspace, $campaignId);
        $campaign->load('account.connection');

        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->campaigns->pause($workspace, $actor, $campaign)->toApi()]);
    }

    public function resume(Request $request, Workspace $workspace, string $campaignId): JsonResponse
    {
        $campaign = $this->findCampaign($workspace, $campaignId);
        $campaign->load('account.connection');

        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->campaigns->publish($workspace, $actor, $campaign, true)->toApi()]);
    }

    public function reconcile(Request $request, Workspace $workspace, string $campaignId): JsonResponse
    {
        $campaign = $this->findCampaign($workspace, $campaignId);
        $campaign->load('account.connection');

        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->campaigns->reconcile($workspace, $actor, $campaign)->toApi()]);
    }

    private function findCampaign(Workspace $workspace, string $campaignId): AdvertisingCampaign
    {
        $campaign = AdvertisingCampaign::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', $campaignId)
            ->first();
        if ($campaign === null) {
            throw new ApiException('not_found', 'Campaign not found.', 404);
        }

        return $campaign;
    }
}
