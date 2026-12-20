<?php

declare(strict_types=1);

namespace App\Modules\Analytics\Http\Controllers;

use App\Modules\Ai\Application\GenerationService;
use App\Modules\Analytics\Application\AnalyticsSyncer;
use App\Modules\Analytics\Application\MetricCatalog;
use App\Modules\Analytics\Domain\MetricObservation;
use App\Modules\Audit\Application\AuditLog;
use App\Modules\Inbox\Jobs\SyncAccountStream;
use App\Modules\Publishing\Domain\PublishingDestination as D;
use App\Modules\SocialConnections\Application\AccountStreamSync;
use App\Modules\SocialConnections\Application\CapabilityGuard;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Analytics (Design.md §4.9): every number has a period, source and freshness; unavailable,
 * not collected and zero are different things; network counts are never added across networks.
 */
final class AnalyticsController
{
    public function __construct(
        private readonly AnalyticsSyncer $syncer,
        private readonly AccountStreamSync $streams,
        private readonly AuditLog $audit,
        private readonly CapabilityGuard $guard,
    ) {}

    public function overview(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        [$from, $to, $brandId] = $this->period($request);
        $accounts = $this->accounts($ctx, $brandId);
        $this->prime($accounts);
        $days = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $days[] = $d->toDateString();
        }
        $observations = MetricObservation::query()->whereIn('social_account_id', $accounts->pluck('id'))->where('granularity', 'day')
            ->whereBetween('period_key', [$from->toDateString(), $to->toDateString()])->get()->groupBy(fn (MetricObservation $o) => $o->social_account_id.'|'.$o->metric_key);
        $published = D::query()->whereIn('social_account_id', $accounts->pluck('id'))->where('status', D::PUBLISHED)
            ->whereBetween('published_at', [$from->startOfDay(), $to->endOfDay()])->get(['social_account_id', 'published_at']);

        $rows = $accounts->map(function (SocialAccount $a) use ($days, $observations, $published): array {
            $state = $this->syncer->supports($a) ? $this->streams->state($a, AnalyticsSyncer::STREAM) : null;
            $metrics = [];
            foreach (MetricCatalog::METRICS as $key => $def) {
                if ($def['scope'] !== 'account') {
                    continue;
                }
                if ($def['source'] === 'autocanvas') {
                    $byDay = $published->where('social_account_id', $a->id)->countBy(fn (D $d) => (string) $d->published_at?->utc()->toDateString());
                    $series = array_map(fn (string $day) => ['date' => $day, 'value' => (int) ($byDay[$day] ?? 0)], $days);
                    $metrics[$key] = ['status' => 'available', 'reason' => null, 'summary' => array_sum(array_column($series, 'value')), 'series' => $series, 'captured_at' => now()->toIso8601String()];

                    continue;
                }
                $reason = $this->unavailable($a, (string) $def['capability'], $state !== null);
                /** @var \Illuminate\Support\Collection<string, MetricObservation> $points */
                $points = $observations->get($a->id.'|'.$key, collect())->keyBy(fn (MetricObservation $o) => $o->period_key);
                $series = array_map(fn (string $day) => ['date' => $day, 'value' => $points->get($day)?->value], $days);
                $known = array_values(array_filter(array_column($series, 'value'), fn ($v) => $v !== null));
                $metrics[$key] = [
                    'status' => $reason !== null ? 'unavailable' : ($known === [] ? 'not_collected' : 'available'),
                    'reason' => $reason,
                    // Stock metrics (followers) show the latest value; flow metrics the period total.
                    'summary' => $known === [] ? null : ($def['kind'] === 'stock' ? end($known) : array_sum($known)),
                    'series' => $series,
                    'captured_at' => $points->max('captured_at')?->toIso8601String(),
                ];
            }

            return [
                'account' => ['id' => $a->id, 'name' => $a->display_name, 'provider' => $a->provider_key, 'brand_id' => $a->brand_id],
                'is_simulated' => $a->provider_key === 'test_network',
                'last_synced_at' => $state?->last_success_at?->toIso8601String(),
                'sync_error' => $state?->last_error,
                'metrics' => $metrics,
            ];
        });

        return new JsonResponse(['data' => [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'timezone' => 'UTC'],
            'accounts' => $rows->values()->all(),
            'definitions' => MetricCatalog::definitions(),
        ]]);
    }

    public function content(Request $request, WorkspaceContext $ctx): JsonResponse
    {
        [$from, $to, $brandId] = $this->period($request);
        $accounts = $this->accounts($ctx, $brandId)->keyBy('id');
        $destinations = D::query()->whereIn('social_account_id', $accounts->keys())->where('status', D::PUBLISHED)
            ->whereBetween('published_at', [$from->startOfDay(), $to->endOfDay()])->with('item')->orderByDesc('published_at')->limit(200)->get();
        $metrics = MetricObservation::query()->whereIn('publishing_destination_id', $destinations->pluck('id'))->get()->groupBy('publishing_destination_id');

        return new JsonResponse(['data' => $destinations->map(function (D $d) use ($accounts, $metrics): array {
            /** @var SocialAccount $account */
            $account = $accounts->get($d->social_account_id);
            $reason = $this->unavailable($account, 'analytics.content.read', $this->syncer->supports($account));
            $values = $metrics->get($d->id, collect())->keyBy('metric_key');
            $out = [];
            foreach (MetricCatalog::POST_METRICS as $key) {
                $o = $values->get($key);
                $out[$key] = ['status' => $reason !== null ? 'unavailable' : ($o === null ? 'not_collected' : 'available'), 'value' => $o?->value, 'captured_at' => $o?->captured_at->toIso8601String()];
            }

            return [
                'destination_id' => $d->id, 'content_id' => $d->content_item_id, 'title' => $d->item->title,
                'account' => ['id' => $account->id, 'name' => $account->display_name, 'provider' => $account->provider_key],
                'is_simulated' => $account->provider_key === 'test_network',
                'published_at' => $d->published_at?->toIso8601String(), 'provider_url' => $d->provider_url,
                'unavailable_reason' => $reason, 'metrics' => $out,
            ];
        })->all()]);
    }

    public function export(Request $request, WorkspaceContext $ctx): StreamedResponse
    {
        [$from, $to, $brandId] = $this->period($request);
        $accounts = $this->accounts($ctx, $brandId)->keyBy('id');
        $rows = MetricObservation::query()->whereIn('social_account_id', $accounts->keys())
            ->where(fn ($q) => $q->where(fn ($d) => $d->where('granularity', 'day')->whereBetween('period_key', [$from->toDateString(), $to->toDateString()]))->orWhere('granularity', 'lifetime'))
            ->orderBy('social_account_id')->orderBy('metric_key')->orderBy('period_key')->get();
        $this->audit->record('analytics.exported', $ctx->workspace, null, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'rows' => $rows->count()]);

        return response()->streamDownload(function () use ($rows, $accounts): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['account', 'network', 'metric', 'definition', 'scope', 'period', 'value', 'source', 'simulated', 'captured_at_utc', 'definition_version'], escape: '');
            foreach ($rows as $o) {
                $def = MetricCatalog::METRICS[$o->metric_key] ?? null;
                $account = $accounts->get($o->social_account_id);
                fputcsv($out, [
                    self::cell((string) $account?->display_name), (string) $account?->provider_key, $o->metric_key, self::cell((string) ($def['description'] ?? '')),
                    $o->publishing_destination_id === null ? 'account' : 'post:'.$o->publishing_destination_id, $o->period_key, $o->value,
                    (string) ($def['source'] ?? 'network'), $o->is_simulated ? 'yes' : 'no', $o->captured_at->utc()->toIso8601String(), $o->definition_version,
                ], escape: '');
            }
            fclose($out);
        }, 'autocanvas-analytics-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evidence-grounded AI analytics insights through the central AI gateway (E10-06). */
    public function insights(Request $request, WorkspaceContext $ctx, GenerationService $generations): JsonResponse
    {
        $data = $request->validate([
            'brand_id' => ['required', 'uuid'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'provider' => ['required', 'string', 'max:40'],
            'billing_mode' => ['required', Rule::in(['auto', 'managed', 'byok'])],
        ]);
        [$from, $to] = $this->period($request);
        $accounts = $this->accounts($ctx, (string) $data['brand_id']);
        $observations = MetricObservation::query()->whereIn('social_account_id', $accounts->pluck('id'))
            ->where('granularity', 'day')->whereBetween('period_key', [$from->toDateString(), $to->toDateString()])
            ->get();
        $summaryLines = ["Period (UTC): {$from->toDateString()} to {$to->toDateString()}."];
        foreach ($accounts as $a) {
            $pubCount = D::query()->where('social_account_id', $a->id)->where('status', D::PUBLISHED)
                ->whereBetween('published_at', [$from->startOfDay(), $to->endOfDay()])->count();
            $summaryLines[] = "Account {$a->display_name} ({$a->provider_key}): posts_published={$pubCount} (AutoCanvas count, comparable).";
            $byMetric = $observations->where('social_account_id', $a->id)->groupBy('metric_key');
            foreach ($byMetric as $key => $points) {
                $def = MetricCatalog::METRICS[$key] ?? null;
                $total = ($def['kind'] ?? 'flow') === 'stock' ? (int) $points->sortBy('period_key')->last()?->value : (int) $points->sum('value');
                $sim = $points->contains('is_simulated', true) ? ', simulated' : '';
                $summaryLines[] = "  - {$key}={$total} (source: network, NOT comparable across networks{$sim})";
            }
        }
        $job = $generations->request($ctx, [
            'task_type' => 'analytics_insight',
            'brand_id' => (string) $data['brand_id'],
            'instructions' => 'Summarize key observations, data gaps, and cautious next experiments.',
            'draft' => implode("\n", $summaryLines),
            'variants' => 1,
            'provider' => (string) $data['provider'],
            'billing_mode' => (string) $data['billing_mode'],
        ], (string) Str::uuid7());

        return new JsonResponse(['data' => ['generation_id' => $job->id]], 202);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string|null} */
    private function period(Request $request): array
    {
        $q = $request->validate(['from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d'], 'brand_id' => ['sometimes', 'uuid']]);
        $to = isset($q['to']) ? CarbonImmutable::parse((string) $q['to'], 'UTC') : CarbonImmutable::now('UTC')->startOfDay();
        $from = isset($q['from']) ? CarbonImmutable::parse((string) $q['from'], 'UTC') : $to->subDays(29);
        if ($from->gt($to) || $from->diffInDays($to) > 366) {
            throw new ApiException('validation_failed', 'The request contains invalid fields.', 422, ['fields' => ['from' => ['Choose a range of up to a year, ending after it starts.']]]);
        }

        return [$from, $to, isset($q['brand_id']) ? (string) $q['brand_id'] : null];
    }

    /** @return Collection<int, SocialAccount> */
    private function accounts(WorkspaceContext $ctx, ?string $brandId): Collection
    {
        return SocialAccount::query()->where('workspace_id', $ctx->workspace->id)->where('status', 'active')
            ->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))->with('capabilities')->orderBy('display_name')->get();
    }

    private function unavailable(SocialAccount $account, string $capability, bool $supported): ?string
    {
        if (! $supported) {
            return 'This network doesn\'t share analytics with apps.';
        }

        return $this->guard->reason($account, $capability);
    }

    /** @param Collection<int, SocialAccount> $accounts */
    private function prime(Collection $accounts): void
    {
        foreach ($accounts as $a) {
            if ($this->syncer->supports($a) && $this->streams->state($a, AnalyticsSyncer::STREAM)->last_attempt_at === null) {
                SyncAccountStream::dispatch($a->id, AnalyticsSyncer::STREAM);
            }
        }
    }

    /** Stops spreadsheet formula injection from names and text. */
    private static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
