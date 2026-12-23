<?php

declare(strict_types=1);

namespace App\Modules\Ai\Application;

use App\Modules\Ai\Domain\AiImageJob;
use App\Modules\Ai\Jobs\RunImageGeneration;
use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Brands\Domain\BrandProfileVersion;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ImageGenerationService
{
    public function __construct(
        private readonly ImageProviderCatalog $catalog,
        private readonly CreditLedger $ledger,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @param  array{brand_id: string, prompt: string, size: string, provider: string, billing_mode: string}  $data
     */
    public function request(WorkspaceContext $ctx, array $data, string $idempotencyKey): AiImageJob
    {
        $ws = $ctx->workspace;
        $existing = AiImageJob::query()->where('workspace_id', $ws->id)->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        $brand = Brand::query()->where('workspace_id', $ws->id)->whereKey($data['brand_id'])->first()
            ?? throw self::invalid('brand_id', 'Choose a brand in this workspace.');
        $profile = $brand->approved_profile_version_id === null ? null : BrandProfileVersion::query()->find($brand->approved_profile_version_id);
        if ($profile === null) {
            throw new ApiException('ai.brand_not_approved', 'Approve this brand\'s profile first: AI only uses approved brand facts.', 422);
        }
        $provider = $data['provider'];
        if (! in_array($provider, $this->catalog->keysFor($ws), true)) {
            throw self::invalid('provider', 'Choose an available AI image provider.');
        }
        if (! in_array($data['size'], $this->catalog->sizes($provider), true)) {
            throw self::invalid('size', 'Choose a supported image size for this provider.');
        }

        $route = $this->catalog->route($ws, $provider, $data['billing_mode']);
        $price = $this->catalog->price($provider);
        $estimate = $price === null ? 0 : CreditLedger::creditsFor($price['usd_per_image_micros']);
        $simulated = $this->catalog->isSimulated($provider);

        $job = DB::transaction(function () use ($ctx, $ws, $brand, $profile, $data, $provider, $route, $estimate, $simulated, $idempotencyKey): AiImageJob {
            $job = AiImageJob::query()->create([
                'id' => (string) Str::uuid7(),
                'workspace_id' => $ws->id,
                'brand_id' => $brand->id,
                'brand_profile_version_id' => $profile->id,
                'user_id' => $ctx->user->id,
                'provider_key' => $provider,
                'model' => (string) $this->catalog->model($provider),
                'billing_route' => $route['route'],
                'prompt' => $data['prompt'],
                'size' => $data['size'],
                'is_simulated' => $simulated,
                'disclosure' => $simulated ? 'Simulated AI image (not a real model)' : 'AI-generated image',
                'reserved_credits' => $route['route'] === 'managed' ? $estimate : 0,
                'idempotency_key' => $idempotencyKey,
            ]);
            if ($route['route'] === 'managed') {
                $this->ledger->reserve($ws, $estimate, "reserve:img:{$job->id}", [
                    'provider_key' => $provider,
                    'model' => $job->model,
                    'billing_route' => 'managed',
                    'actor_id' => $ctx->user->id,
                    'note' => 'Reserved for AI image generation',
                ]);
            }
            $this->audit->record('ai.image_requested', $ws, $job, ['provider' => $provider, 'route' => $route['route'], 'size' => $data['size']]);

            return $job;
        });

        RunImageGeneration::dispatch($job->id)->afterCommit();

        return $job->refresh();
    }

    private static function invalid(string $field, string $message): ApiException
    {
        return new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => [$field => [$message]]]);
    }
}
