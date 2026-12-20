<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Http\Controllers;

use App\Modules\Advertising\Application\AdvertisingProviderRegistry;
use App\Modules\Advertising\Application\CreativeStudioService;
use App\Modules\Advertising\Application\UnifiedBriefService;
use App\Modules\Advertising\Domain\AdvertisingCampaignBrief;
use App\Modules\Advertising\Domain\AdvertisingCreative;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

final class AdvertisingBuilderController extends Controller
{
    public function __construct(
        private readonly UnifiedBriefService $briefs,
        private readonly CreativeStudioService $creatives,
    ) {}

    public function listBriefs(Workspace $workspace): JsonResponse
    {
        $rows = AdvertisingCampaignBrief::query()
            ->where('workspace_id', $workspace->id)
            ->orderByDesc('created_at')
            ->get();

        return response()->json(['data' => $rows->map(fn (AdvertisingCampaignBrief $b): array => $b->toApi())->values()]);
    }

    public function storeBrief(Request $request, Workspace $workspace): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'brand_id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'min:1', 'max:200'],
            'objective' => ['required', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:2000'],
            'target_audience' => ['nullable', 'string', 'max:500'],
            'geo_market' => ['nullable', 'string', 'max:200'],
            'offer' => ['nullable', 'string', 'max:300'],
            'landing_page_url' => ['nullable', 'string', 'max:500'],
            'primary_cta' => ['nullable', 'string', 'max:60'],
            'conversion_goal' => ['nullable', 'string', 'max:100'],
            'targets' => ['required', 'array', 'min:1'],
            'targets.*.account_id' => ['required', 'uuid'],
            'targets.*.campaign_type' => ['required', 'string', 'max:64'],
            'targets.*.objective' => ['required', 'string', 'max:64'],
            'targets.*.daily_budget_minor' => ['nullable', 'integer', 'min:0'],
            'targets.*.special_ad_categories' => ['nullable', 'array'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $brief = $this->briefs->create($workspace, $actor, $data);

        return response()->json(['data' => $brief->toDetailApi()], 201);
    }

    public function showBrief(Workspace $workspace, string $briefId): JsonResponse
    {
        $brief = $this->findBrief($workspace, $briefId);
        $brief->load('campaigns');

        return response()->json(['data' => $brief->toDetailApi()]);
    }

    public function launchBrief(Request $request, Workspace $workspace, string $briefId): JsonResponse
    {
        $brief = $this->findBrief($workspace, $briefId);
        /** @var array{confirm_launch: bool} $data */
        $data = $request->validate(['confirm_launch' => ['required', 'boolean']]);

        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $this->briefs->launch($workspace, $actor, $brief, (bool) $data['confirm_launch'])]);
    }

    public function listCreatives(Request $request, Workspace $workspace): JsonResponse
    {
        $query = AdvertisingCreative::query()->where('workspace_id', $workspace->id);

        $provider = $request->query('provider');
        if (is_string($provider) && in_array($provider, AdvertisingProviderRegistry::keys(), true)) {
            $query->where('provider', $provider);
        }
        $origin = $request->query('origin');
        if (is_string($origin) && in_array($origin, [AdvertisingCreative::ORIGIN_DARK_AD, AdvertisingCreative::ORIGIN_PROMOTED_POST], true)) {
            $query->where('origin', $origin);
        }

        $rows = $query->orderByDesc('created_at')->get();

        return response()->json(['data' => $rows->map(fn (AdvertisingCreative $c): array => $c->toApi())->values()]);
    }

    public function storeCreative(Request $request, Workspace $workspace): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'campaign_id' => ['nullable', 'uuid'],
            'media_asset_id' => ['nullable', 'uuid'],
            'provider' => ['required', 'string', Rule::in(AdvertisingProviderRegistry::keys())],
            'format' => ['required', 'string', Rule::in(['image', 'video', 'carousel', 'search_rsa', 'document', 'spark_ad'])],
            'headline' => ['required', 'string', 'min:1', 'max:200'],
            'primary_text' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:500'],
            'cta' => ['nullable', 'string', 'max:60'],
            'destination_url' => ['nullable', 'string', 'max:500'],
            'aspect_ratio' => ['nullable', 'string', 'max:20'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $creative = $this->creatives->createDarkAd($workspace, $actor, $data);

        return response()->json(['data' => $creative->toApi()], 201);
    }

    public function promotePost(Request $request, Workspace $workspace): JsonResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'content_id' => ['required', 'uuid'],
            'provider' => ['required', 'string', Rule::in(AdvertisingProviderRegistry::keys())],
            'campaign_id' => ['nullable', 'uuid'],
            'headline' => ['required', 'string', 'min:1', 'max:160'],
            'primary_text' => ['nullable', 'string', 'max:2000'],
            'cta' => ['nullable', 'string', 'max:40'],
            'destination_url' => ['nullable', 'string', 'max:500'],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $creative = $this->creatives->promoteOrganicPost($workspace, $actor, $data);

        return response()->json(['data' => $creative->toApi()], 201);
    }

    public function validateCreative(Workspace $workspace, string $creativeId): JsonResponse
    {
        $creative = $this->findCreative($workspace, $creativeId);

        return response()->json(['data' => $this->creatives->validate($creative)->toApi()]);
    }

    public function previews(Workspace $workspace, string $creativeId): JsonResponse
    {
        $creative = $this->findCreative($workspace, $creativeId);

        return response()->json(['data' => $this->creatives->previews($creative)]);
    }

    private function findBrief(Workspace $workspace, string $briefId): AdvertisingCampaignBrief
    {
        $brief = AdvertisingCampaignBrief::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', $briefId)
            ->first();
        if ($brief === null) {
            throw new ApiException('not_found', 'Campaign brief not found.', 404);
        }

        return $brief;
    }

    private function findCreative(Workspace $workspace, string $creativeId): AdvertisingCreative
    {
        $creative = AdvertisingCreative::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', $creativeId)
            ->first();
        if ($creative === null) {
            throw new ApiException('not_found', 'Creative not found.', 404);
        }

        return $creative;
    }
}
