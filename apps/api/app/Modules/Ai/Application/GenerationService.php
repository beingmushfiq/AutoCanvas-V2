<?php

declare(strict_types=1);

namespace App\Modules\Ai\Application;

use App\Modules\Ai\Domain\AiGenerationJob;
use App\Modules\Ai\Jobs\RunGeneration;
use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Brands\Domain\BrandProfileVersion;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\PublishingConnector;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lifecycle (AI_SYSTEM.md §4): request → policy check → estimate → reserve → queued → running →
 * completed | failed. Duplicate requests with the same idempotency key return the first job.
 */
final class GenerationService
{
    public function __construct(
        private readonly ProviderCatalog $catalog,
        private readonly PromptBuilder $prompts,
        private readonly CreditLedger $ledger,
        private readonly ConnectorRegistry $connectors,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @param  array{task_type: string, brand_id: string, instructions: string, draft?: string|null, target_language?: string|null, variants?: int, provider: string, billing_mode: string, source_feed_item_ids?: list<string>, destination_account_ids?: list<string>}  $data
     */
    public function request(WorkspaceContext $ctx, array $data, string $idempotencyKey): AiGenerationJob
    {
        $ws = $ctx->workspace;
        $existing = AiGenerationJob::query()->where('workspace_id', $ws->id)->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        $brand = Brand::query()->where('workspace_id', $ws->id)->whereKey($data['brand_id'])->first()
            ?? throw self::invalid('brand_id', 'Choose a brand in this workspace.');
        $profile = $brand->approved_profile_version_id === null ? null : BrandProfileVersion::query()->find($brand->approved_profile_version_id);
        if ($profile === null) {
            throw new ApiException('ai.brand_not_approved', 'Approve this brand\'s profile first: AI only uses approved brand facts.', 422);
        }
        $sources = $this->sources($ctx, $data['source_feed_item_ids'] ?? []);
        $maxLength = $this->maxLength($ctx, $brand, $data['destination_account_ids'] ?? []);
        $provider = $data['provider'];
        if (! in_array($provider, $this->catalog->keysFor($ws), true)) {
            throw self::invalid('provider', 'Choose an available AI provider.');
        }
        $route = $this->catalog->route($ws, $provider, $data['billing_mode']);
        $input = [
            'instructions' => $data['instructions'],
            'draft' => $data['draft'] ?? null,
            'target_language' => $data['target_language'] ?? null,
            'variants' => $data['variants'] ?? 3,
            'max_length' => $maxLength,
            'source_feed_item_ids' => $sources->pluck('id')->all(),
            'destination_account_ids' => $data['destination_account_ids'] ?? [],
        ];

        // Estimate from the real prompt and the maximum output, so the reservation covers the run.
        $prompt = $this->prompts->build($data['task_type'], $brand, $profile, $input, $sources);
        $inputTokens = (int) ceil(mb_strlen($prompt['system'].$prompt['user']) / 3.5);
        $estimate = CreditLedger::creditsFor($this->catalog->costUsdMicros($provider, $inputTokens, (int) config('ai.max_output_tokens')));

        $job = DB::transaction(function () use ($ctx, $ws, $brand, $profile, $data, $provider, $route, $input, $estimate, $idempotencyKey): AiGenerationJob {
            $job = AiGenerationJob::query()->create([
                'id' => (string) Str::uuid7(),
                'workspace_id' => $ws->id, 'brand_id' => $brand->id, 'brand_profile_version_id' => $profile->id, 'user_id' => $ctx->user->id,
                'task_type' => $data['task_type'], 'provider_key' => $provider, 'model' => (string) $this->catalog->model($provider),
                'billing_route' => $route['route'], 'prompt_template' => PromptBuilder::TEMPLATES[$data['task_type']],
                'input' => $input, 'reserved_credits' => $route['route'] === 'managed' ? $estimate : 0,
                'idempotency_key' => $idempotencyKey,
            ]);
            if ($route['route'] === 'managed') {
                $this->ledger->reserve($ws, $estimate, "reserve:{$job->id}", [
                    'ai_generation_job_id' => $job->id, 'provider_key' => $provider, 'model' => $job->model,
                    'billing_route' => 'managed', 'actor_id' => $ctx->user->id,
                ]);
            }
            $this->audit->record('ai.generation_requested', $ws, $job, ['provider' => $provider, 'route' => $route['route'], 'task' => $data['task_type']]);

            return $job;
        });
        RunGeneration::dispatch($job->id)->afterCommit();

        return $job->refresh();
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<int, FeedItem>
     */
    private function sources(WorkspaceContext $ctx, array $ids): Collection
    {
        $items = FeedItem::query()->where('workspace_id', $ctx->workspace->id)->whereIn('id', $ids)->get();
        if ($items->count() !== count(array_unique($ids))) {
            throw self::invalid('source_feed_item_ids', 'Choose sources from this workspace\'s feed.');
        }

        return $items;
    }

    /**
     * The shortest text limit among the chosen accounts' networks, so drafts fit everywhere.
     *
     * @param  list<string>  $ids
     */
    private function maxLength(WorkspaceContext $ctx, Brand $brand, array $ids): ?int
    {
        if ($ids === []) {
            return null;
        }
        $accounts = SocialAccount::query()->where('workspace_id', $ctx->workspace->id)->where('brand_id', $brand->id)->whereIn('id', $ids)->get();
        if ($accounts->count() !== count(array_unique($ids))) {
            throw self::invalid('destination_account_ids', 'Choose accounts assigned to this brand.');
        }
        $limits = $accounts->map(function (SocialAccount $a): ?int {
            $c = $this->connectors->available()[$a->provider_key] ?? null;

            return $c instanceof PublishingConnector ? (int) $c->publishingLimits()['max_text_length'] : null;
        })->filter();

        return $limits->isEmpty() ? null : (int) $limits->min();
    }

    private static function invalid(string $field, string $message): ApiException
    {
        return new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => [$field => [$message]]]);
    }
}
