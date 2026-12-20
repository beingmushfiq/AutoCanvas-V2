<?php

declare(strict_types=1);

namespace App\Modules\Ai\Jobs;

use App\Modules\Ai\Application\OutputChecker;
use App\Modules\Ai\Application\PromptBuilder;
use App\Modules\Ai\Application\ProviderCatalog;
use App\Modules\Ai\Domain\AiGenerationJob;
use App\Modules\Ai\Domain\AiGenerationOutput;
use App\Modules\Ai\Providers\ProviderError;
use App\Modules\Ai\Providers\TextRequest;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Brands\Domain\BrandProfileVersion;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Growth\Application\ProviderCosts;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Runs one generation exactly once, then settles its credits. */
final class RunGeneration implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public readonly string $jobId)
    {
        $this->onQueue('ai');
    }

    public function handle(ProviderCatalog $catalog, PromptBuilder $prompts, OutputChecker $checker, CreditLedger $ledger): void
    {
        // Atomic claim: a duplicate delivery finds nothing to do.
        $claimed = AiGenerationJob::query()->whereKey($this->jobId)->where('status', AiGenerationJob::QUEUED)
            ->update(['status' => AiGenerationJob::RUNNING, 'started_at' => now()]);
        if ($claimed === 0) {
            return;
        }
        $job = AiGenerationJob::query()->with('brand')->findOrFail($this->jobId);
        $workspace = Workspace::query()->findOrFail($job->workspace_id);

        try {
            $route = $catalog->route($workspace, $job->provider_key, $job->billing_route);
            $profile = BrandProfileVersion::query()->findOrFail($job->brand_profile_version_id);
            $sources = FeedItem::query()->where('workspace_id', $workspace->id)->whereIn('id', $job->input['source_feed_item_ids'] ?? [])->get();
            /** @var array{instructions: string, draft?: string|null, target_language?: string|null, variants: int, max_length?: int|null} $input */
            $input = $job->input;
            $prompt = $prompts->build($job->task_type, $job->brand, $profile, $input, $sources);
            $result = $catalog->provider($job->provider_key)->generate(
                new TextRequest($job->model, $prompt['system'], $prompt['user'], (int) config('ai.max_output_tokens')),
                $route['api_key'],
            );
        } catch (ProviderError|ApiException $e) {
            $this->fail($job, $workspace, $ledger, $e->errorCode, $e->getMessage());
            if ($e instanceof ProviderError && $e->errorCode === ProviderError::AUTH && $job->billing_route === 'byok') {
                $catalog->workspaceKey($workspace, $job->provider_key)?->forceFill(['status' => 'invalid', 'last_error' => $e->getMessage()])->save();
            }

            return;
        } catch (Throwable $e) {
            Log::error('AI generation crashed', ['job_id' => $job->id, 'exception' => $e::class]);
            $this->fail($job, $workspace, $ledger, 'ai.failed', 'Something went wrong while generating. No credits were charged.');

            return;
        }

        $variants = $checker->check($result->text, (int) $job->input['variants'], $profile->profile, $job->input['max_length'] ?? null, $this->urls($sources), $result->truncated);
        foreach ($variants as $i => $variant) {
            AiGenerationOutput::query()->create([
                'ai_generation_job_id' => $job->id, 'workspace_id' => $workspace->id, 'position' => $i,
                'text' => $variant['text'], 'issues' => $variant['issues'], 'created_at' => now(),
            ]);
        }

        $costMicros = $catalog->costUsdMicros($job->provider_key, $result->inputTokens, $result->outputTokens);
        $usage = ['input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens, 'model' => $result->model];
        $ledgerAttributes = [
            'ai_generation_job_id' => $job->id, 'provider_key' => $job->provider_key, 'model' => $result->model,
            'billing_route' => $job->billing_route, 'quantity' => ['input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens],
            'amount_usd_micros' => $costMicros, 'price_verified_at' => $catalog->price($job->provider_key)['verified_at'] ?? null, 'actor_id' => $job->user_id,
        ];
        $charged = 0;
        if ($job->billing_route === 'managed') {
            $charged = CreditLedger::creditsFor($costMicros);
            $ledger->settle($workspace, $job->id, $job->reserved_credits, $charged, $ledgerAttributes);
        } else {
            $ledger->recordUsage($workspace, $job->id, $ledgerAttributes); // provider bills the workspace directly
        }
        $job->forceFill(['status' => AiGenerationJob::COMPLETED, 'usage' => $usage + ['cost_usd_micros' => $costMicros], 'charged_credits' => $charged, 'completed_at' => now()])->save();
        ProviderCosts::aiTextCompleted($workspace->id, $job->id, $job->provider_key, $costMicros, $job->provider_key === 'simulated');
    }

    /**
     * @param  iterable<FeedItem>  $sources
     * @return list<string>
     */
    private function urls(iterable $sources): array
    {
        $urls = [];
        foreach ($sources as $s) {
            if ($s->canonical_url !== null) {
                $urls[] = $s->canonical_url;
            }
        }

        return $urls;
    }

    private function fail(AiGenerationJob $job, Workspace $workspace, CreditLedger $ledger, string $code, string $message): void
    {
        $ledger->settle($workspace, $job->id, $job->reserved_credits, 0, ['ai_generation_job_id' => $job->id, 'provider_key' => $job->provider_key, 'billing_route' => $job->billing_route, 'note' => 'Released: generation failed']);
        $job->forceFill(['status' => AiGenerationJob::FAILED, 'error_code' => $code, 'error_message' => mb_substr($message, 0, 500), 'completed_at' => now()])->save();
    }
}
