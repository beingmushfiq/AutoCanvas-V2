<?php

declare(strict_types=1);

namespace App\Modules\Ai\Http\Controllers;

use App\Modules\Ai\Application\GenerationService;
use App\Modules\Ai\Application\ImageGenerationService;
use App\Modules\Ai\Application\ImageProviderCatalog;
use App\Modules\Ai\Application\OutputChecker;
use App\Modules\Ai\Application\PromptBuilder;
use App\Modules\Ai\Application\ProviderCatalog;
use App\Modules\Ai\Application\ProviderKeyService;
use App\Modules\Ai\Domain\AiGenerationJob;
use App\Modules\Ai\Domain\AiGenerationOutput;
use App\Modules\Ai\Domain\AiImageJob;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Billing\Domain\CreditLedgerEntry;
use App\Modules\Brands\Domain\BrandProfileVersion;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Media\Application\MediaStorage;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AiController
{
    private const TYPICAL_INPUT_TOKENS = 1500;

    public function __construct(
        private readonly ProviderCatalog $catalog,
        private readonly GenerationService $generations,
        private readonly ImageProviderCatalog $imageCatalog,
        private readonly ImageGenerationService $imageGenerations,
        private readonly MediaStorage $storage,
        private readonly ProviderKeyService $keys,
        private readonly CreditLedger $ledger,
    ) {}

    public function providers(WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->catalog->describe($ctx->workspace, self::TYPICAL_INPUT_TOKENS)]);
    }

    public function index(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $f = $request->validate(['brand_id' => ['sometimes', 'uuid']]);
        $jobs = $ctx->workspace->aiGenerations()->with(['outputs', 'brand', 'user'])
            ->when(isset($f['brand_id']), fn ($q) => $q->where('brand_id', $f['brand_id']))
            ->latest()->orderByDesc('id')->limit(30)->get();

        return new JsonResponse(['data' => $jobs->map(fn (AiGenerationJob $j) => $this->job($j))->all()]);
    }

    public function show(Workspace $workspace, AiGenerationJob $aiGeneration): JsonResponse
    {
        return new JsonResponse(['data' => $this->job($aiGeneration->load(['outputs', 'brand', 'user']))]);
    }

    public function store(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        /** @var array{task_type: string, brand_id: string, instructions: string, draft?: string|null, target_language?: string|null, variants?: int, provider: string, billing_mode: string, source_feed_item_ids?: list<string>, destination_account_ids?: list<string>} $data */
        $data = $request->validate([
            'task_type' => ['required', Rule::in(array_keys(PromptBuilder::TEMPLATES))],
            'brand_id' => ['required', 'uuid'],
            'instructions' => ['required', 'string', 'min:3', 'max:4000'],
            'draft' => ['required_if:task_type,rewrite,reply,translation', 'nullable', 'string', 'max:5000'],
            'target_language' => ['nullable', 'string', 'max:60'],
            'variants' => ['sometimes', 'integer', 'min:1', 'max:5'],
            'provider' => ['required', 'string', 'max:40'],
            'billing_mode' => ['required', Rule::in(['auto', 'managed', 'byok'])],
            'source_feed_item_ids' => ['sometimes', 'array', 'max:5'],
            'source_feed_item_ids.*' => ['uuid', 'distinct'],
            'destination_account_ids' => ['sometimes', 'array', 'max:10'],
            'destination_account_ids.*' => ['uuid', 'distinct'],
        ]);
        $key = $request->header('Idempotency-Key');
        $key = is_string($key) && preg_match('/^[A-Za-z0-9_-]{8,100}$/', $key) === 1 ? $key : (string) Str::uuid7();
        $job = $this->generations->request($ctx, $data, $key);

        return new JsonResponse(['data' => $this->job($job->load(['outputs', 'brand', 'user']))], 202);
    }

    public function credits(WorkspaceContext $ctx): JsonResponse
    {
        $this->ledger->ensureMonthlyAllowance($ctx->workspace);
        $seeLedger = $ctx->can('billing.manage') || $ctx->can('workspace.manage');
        $entries = $seeLedger ? CreditLedgerEntry::query()->where('workspace_id', $ctx->workspace->id)->latest()->orderByDesc('id')->limit(50)->get() : collect();

        return new JsonResponse(['data' => [
            'balance' => $this->ledger->balance($ctx->workspace),
            'monthly_allowance' => $this->ledger->monthlyAllowance($ctx->workspace),
            'credit_usd' => (int) config('billing.credit_usd_micros') / 1_000_000,
            'period' => now()->utc()->format('Y-m'),
            'resets_at' => now()->utc()->startOfMonth()->addMonth()->toIso8601String(),
            'low_credit_threshold' => $ctx->workspace->low_credit_threshold,
            'entries' => $seeLedger ? $entries->map(fn (CreditLedgerEntry $e) => [
                'id' => $e->id, 'type' => $e->entry_type, 'credits' => $e->credits, 'balance_after' => $e->balance_after,
                'generation_id' => $e->ai_generation_job_id, 'provider' => $e->provider_key, 'model' => $e->model,
                'billing_route' => $e->billing_route, 'quantity' => $e->quantity, 'amount_usd_micros' => $e->amount_usd_micros,
                'note' => $e->note, 'created_at' => $e->created_at->toIso8601String(),
            ])->all() : null,
        ]]);
    }

    public function updateCreditAlert(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $validated = $request->validate([
            'low_credit_threshold' => ['present', 'nullable', 'integer', 'min:1', 'max:1000000'],
        ]);
        $threshold = $validated['low_credit_threshold'];
        $ctx->workspace->forceFill([
            'low_credit_threshold' => $threshold,
            'low_credit_alerted_period' => null,
        ])->save();

        return $this->credits($ctx);
    }

    public function imageProviders(WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $this->imageCatalog->describe($ctx->workspace)]);
    }

    public function images(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        $f = $request->validate(['brand_id' => ['sometimes', 'uuid']]);
        $jobs = $ctx->workspace->aiImages()->with(['brand', 'user', 'mediaAsset.renditions'])
            ->when(isset($f['brand_id']), fn ($q) => $q->where('brand_id', $f['brand_id']))
            ->latest()->orderByDesc('id')->limit(30)->get();

        return new JsonResponse(['data' => $jobs->map(fn (AiImageJob $j) => $this->imageJob($j))->all()]);
    }

    public function showImage(Workspace $workspace, AiImageJob $aiImage): JsonResponse
    {
        return new JsonResponse(['data' => $this->imageJob($aiImage->load(['brand', 'user', 'mediaAsset.renditions']))]);
    }

    public function storeImage(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        /** @var array{brand_id: string, prompt: string, size: string, provider: string, billing_mode: string} $data */
        $data = $request->validate([
            'brand_id' => ['required', 'uuid'],
            'prompt' => ['required', 'string', 'min:3', 'max:2000'],
            'size' => ['required', Rule::in(['1024x1024', '1024x1536', '1536x1024'])],
            'provider' => ['required', 'string', 'max:40'],
            'billing_mode' => ['required', Rule::in(['auto', 'managed', 'byok'])],
        ]);
        $key = $request->header('Idempotency-Key');
        $key = is_string($key) && preg_match('/^[A-Za-z0-9_-]{8,100}$/', $key) === 1 ? $key : (string) Str::uuid7();
        $job = $this->imageGenerations->request($ctx, $data, $key);

        return new JsonResponse(['data' => $this->imageJob($job->load(['brand', 'user', 'mediaAsset.renditions']))], 202);
    }

    public function saveKey(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $provider): JsonResponse
    {
        $plain = (string) $request->validate(['api_key' => ['required', 'string', 'min:10', 'max:500']])['api_key'];
        $this->keys->save($ctx, $provider, $plain);

        return $this->providers($ctx);
    }

    public function testKey(WorkspaceContext $ctx, Workspace $workspace, string $provider): JsonResponse
    {
        $this->keys->test($this->catalog->workspaceKey($workspace, $provider) ?? throw new ApiException('not_found', 'Not found.', 404));

        return $this->providers($ctx);
    }

    public function deleteKey(WorkspaceContext $ctx, Workspace $workspace, string $provider): Response
    {
        $this->keys->delete($ctx, $this->catalog->workspaceKey($workspace, $provider) ?? throw new ApiException('not_found', 'Not found.', 404));

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function job(AiGenerationJob $j): array
    {
        $profileVersion = $j->brand_profile_version_id ? BrandProfileVersion::query()->whereKey($j->brand_profile_version_id)->value('version') : null;
        $sources = FeedItem::query()->where('workspace_id', $j->workspace_id)->whereIn('id', $j->input['source_feed_item_ids'] ?? [])->get(['id', 'title', 'canonical_url']);

        return [
            'id' => $j->id,
            'task_type' => $j->task_type,
            'status' => $j->status,
            'brand' => ['id' => $j->brand_id, 'name' => $j->brand->name, 'profile_version' => $profileVersion],
            'provider' => $j->provider_key,
            'provider_name' => (string) config("ai.providers.{$j->provider_key}.name"),
            'is_simulated' => $this->catalog->isSimulated($j->provider_key),
            'model' => $j->model,
            'billing_route' => $j->billing_route,
            'prompt_template' => $j->prompt_template,
            'instructions' => $j->input['instructions'] ?? '',
            'max_length' => $j->input['max_length'] ?? null,
            'sources' => $sources->map(fn (FeedItem $s) => ['id' => $s->id, 'title' => $s->title, 'url' => $s->canonical_url])->all(),
            'reserved_credits' => $j->reserved_credits,
            'charged_credits' => $j->charged_credits,
            'usage' => $j->usage,
            'error' => $j->error_code ? ['code' => $j->error_code, 'message' => $j->error_message] : null,
            'outputs' => $j->outputs->map(fn (AiGenerationOutput $o) => [
                'id' => $o->id,
                'text' => $o->text,
                'moderation_status' => OutputChecker::moderationStatus($o->issues),
                'issues' => $o->issues,
            ])->all(),
            'requested_by' => $j->user?->name,
            'created_at' => $j->created_at->toIso8601String(),
            'completed_at' => $j->completed_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function imageJob(AiImageJob $j): array
    {
        $profileVersion = $j->brand_profile_version_id ? BrandProfileVersion::query()->whereKey($j->brand_profile_version_id)->value('version') : null;
        $asset = $j->mediaAsset;
        $thumb = $asset?->thumbnail();
        $thumbUrl = $thumb !== null
            ? $this->storage->temporaryUrl($thumb->storage_key, now()->addMinutes(10))
            : ($asset !== null && $asset->status === 'ready' ? $this->storage->temporaryUrl($asset->storage_key, now()->addMinutes(10)) : null);

        return [
            'id' => $j->id,
            'status' => $j->status,
            'brand' => ['id' => $j->brand_id, 'name' => $j->brand->name, 'profile_version' => $profileVersion],
            'provider' => $j->provider_key,
            'provider_name' => (string) config("ai.image_providers.{$j->provider_key}.name"),
            'is_simulated' => $j->is_simulated,
            'model' => $j->model,
            'billing_route' => $j->billing_route,
            'prompt' => $j->prompt,
            'size' => $j->size,
            'disclosure' => $j->disclosure,
            'media_asset_id' => $j->media_asset_id,
            'media_status' => $asset?->status,
            'thumbnail_url' => $thumbUrl,
            'reserved_credits' => $j->reserved_credits,
            'charged_credits' => $j->charged_credits,
            'error' => $j->error_code ? ['code' => $j->error_code, 'message' => $j->error_message] : null,
            'requested_by' => $j->user?->name,
            'created_at' => $j->created_at->toIso8601String(),
            'completed_at' => $j->completed_at?->toIso8601String(),
        ];
    }
}
