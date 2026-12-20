<?php

declare(strict_types=1);

namespace App\Modules\Ai\Jobs;

use App\Modules\Ai\Application\ImageProviderCatalog;
use App\Modules\Ai\Domain\AiImageJob;
use App\Modules\Ai\Providers\ImageRequest;
use App\Modules\Ai\Providers\ProviderError;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Growth\Application\ProviderCosts;
use App\Modules\Media\Application\MediaStorage;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Media\Jobs\ProcessMediaAsset;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use finfo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Generates one AI image, strictly validates the returned bytes (no SVG/HTML), stores it in the
 * private media library labelled synthetic, dispatches thumbnail processing, and settles credits.
 */
final class RunImageGeneration implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const ALLOWED_MIMES = ['image/png', 'image/jpeg', 'image/webp'];

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public readonly string $jobId)
    {
        $this->onQueue('ai');
    }

    public function handle(ImageProviderCatalog $catalog, MediaStorage $storage, CreditLedger $ledger): void
    {
        $claimed = AiImageJob::query()->whereKey($this->jobId)->where('status', AiImageJob::QUEUED)
            ->update(['status' => AiImageJob::RUNNING, 'started_at' => now()]);
        if ($claimed === 0) {
            return;
        }
        $job = AiImageJob::query()->findOrFail($this->jobId);
        $workspace = Workspace::query()->findOrFail($job->workspace_id);

        try {
            $route = $catalog->route($workspace, $job->provider_key, $job->billing_route);
            $result = $catalog->provider($job->provider_key)->generate(
                new ImageRequest($job->model, $job->prompt, $job->size),
                $route['api_key'],
            );

            // Inspect real bytes — never trust provider headers or inline markup.
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->buffer($result->bytes);
            if (! is_string($detected) || ! in_array($detected, self::ALLOWED_MIMES, true)) {
                throw new ProviderError(ProviderError::UNAVAILABLE, 'The provider returned an unsupported file type. No credits were charged.');
            }
            $info = @getimagesizefromstring($result->bytes);
            if ($info === false || $info[0] <= 0 || $info[1] <= 0 || ($info[0] * $info[1]) > 40_000_000) {
                throw new ProviderError(ProviderError::UNAVAILABLE, 'The provider returned invalid image dimensions. No credits were charged.');
            }

            $assetId = (string) Str::uuid7();
            $key = MediaAsset::keyFor($workspace->id, $assetId);
            $ext = match ($detected) {
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
                default => 'png',
            };
            $storage->put($key, $result->bytes, $detected);

            $asset = MediaAsset::query()->create([
                'id' => $assetId,
                'workspace_id' => $workspace->id,
                'brand_id' => $job->brand_id,
                'uploaded_by' => $job->user_id,
                'storage_key' => $key,
                'filename' => "ai-image-{$job->id}.{$ext}",
                'declared_mime' => $detected,
                'mime_type' => $detected,
                'size_bytes' => strlen($result->bytes),
                'width' => $info[0],
                'height' => $info[1],
                'checksum_sha256' => hash('sha256', $result->bytes),
                'alt_text' => mb_substr($job->prompt, 0, 200),
                'rights_status' => 'owned',
                'origin' => 'library',
                'content_class' => 'synthetic',
                'disclosure' => $job->disclosure,
                'status' => MediaAsset::PROCESSING,
            ]);
            ProcessMediaAsset::dispatch($asset->id);
        } catch (ProviderError|ApiException $e) {
            $this->fail($job, $workspace, $ledger, $e->errorCode, $e->getMessage());
            if ($e instanceof ProviderError && $e->errorCode === ProviderError::AUTH && $job->billing_route === 'byok') {
                $catalog->workspaceKey($workspace, $job->provider_key)?->forceFill(['status' => 'invalid', 'last_error' => $e->getMessage()])->save();
            }

            return;
        } catch (Throwable $e) {
            Log::error('AI image generation crashed', ['job_id' => $job->id, 'exception' => $e::class]);
            $this->fail($job, $workspace, $ledger, 'ai.failed', 'Something went wrong while generating the image. No credits were charged.');

            return;
        }

        $price = $catalog->price($job->provider_key);
        $costMicros = $price['usd_per_image_micros'] ?? 0;
        $ledgerAttributes = [
            'provider_key' => $job->provider_key,
            'model' => $result->model,
            'billing_route' => $job->billing_route,
            'quantity' => ['images' => 1],
            'amount_usd_micros' => $costMicros,
            'price_verified_at' => $price['verified_at'] ?? null,
            'actor_id' => $job->user_id,
            'note' => 'AI image generation',
        ];
        $charged = 0;
        if ($job->billing_route === 'managed') {
            $charged = CreditLedger::creditsFor($costMicros);
            $ledger->settle($workspace, "img:{$job->id}", $job->reserved_credits, $charged, $ledgerAttributes);
        } else {
            $ledger->recordUsage($workspace, "img:{$job->id}", $ledgerAttributes);
        }

        $job->forceFill([
            'status' => AiImageJob::COMPLETED,
            'media_asset_id' => $asset->id,
            'usage' => ['images' => 1, 'mime_type' => $detected, 'width' => $info[0], 'height' => $info[1], 'cost_usd_micros' => $costMicros],
            'charged_credits' => $charged,
            'completed_at' => now(),
        ])->save();
        ProviderCosts::aiImageCompleted($workspace->id, $job->id, $job->provider_key, $job->provider_key === 'simulated');
    }

    private function fail(AiImageJob $job, Workspace $workspace, CreditLedger $ledger, string $code, string $message): void
    {
        $ledger->settle($workspace, "img:{$job->id}", $job->reserved_credits, 0, [
            'provider_key' => $job->provider_key,
            'billing_route' => $job->billing_route,
            'note' => 'Released: image generation failed',
        ]);
        $job->forceFill([
            'status' => AiImageJob::FAILED,
            'error_code' => $code,
            'error_message' => mb_substr($message, 0, 500),
            'completed_at' => now(),
        ])->save();
    }
}
