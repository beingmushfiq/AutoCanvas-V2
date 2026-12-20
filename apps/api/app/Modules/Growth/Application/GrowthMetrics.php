<?php

declare(strict_types=1);

namespace App\Modules\Growth\Application;

use App\Modules\Analytics\Domain\MetricObservation;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Growth\Domain\ProviderCost;
use App\Modules\LocalPresence\Domain\GbpConnection;
use App\Modules\LocalPresence\Domain\GbpLocation;
use App\Modules\LocalPresence\Domain\GbpReply;
use App\Modules\LocalPresence\Domain\GbpReview;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Ugc\Domain\UgcCampaign;
use App\Modules\Ugc\Domain\UgcDeliverable;
use App\Modules\Website\Domain\WebsiteFormSubmission;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Domain\WebsiteRelease;
use App\Modules\WhatsApp\Domain\WaConversation;
use App\Modules\WhatsApp\Domain\WaMessage;
use App\Modules\WhatsApp\Domain\WaNumber;
use Carbon\CarbonInterface;

/**
 * Cross-service metrics and usage (E18-04, E18-05). Each figure carries its own definition and
 * source and stays within its service: figures from different services are never added up or
 * presented as the same thing (D-167).
 *
 * @phpstan-type Metric array{key: string, label: string, value: int|float|null, unit: string, definition: string, source: string, comparable: bool}
 */
final class GrowthMetrics
{
    public function __construct(private readonly Entitlements $entitlements) {}

    /** @return list<array{service: string, metrics: list<Metric>}> */
    public function metrics(WorkspaceContext $ctx, int $days, ?string $brandId): array
    {
        $ws = $ctx->workspace->id;
        $since = now()->subDays($days)->startOfDay();
        $groups = [];
        $m = fn (string $key, string $label, int|float|null $value, string $unit, string $definition, string $source, bool $comparable = false): array => compact('key', 'label', 'value', 'unit', 'definition', 'source', 'comparable');

        if (ServiceRegistry::visible($ctx, 'content')) {
            $accounts = SocialAccount::query()->where('workspace_id', $ws)->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))->pluck('id')->all();
            $items = ContentItem::query()->where('workspace_id', $ws)->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))->pluck('id')->all();
            $obs = MetricObservation::query()->whereIn('social_account_id', $accounts)->where('metric_key', 'impressions')->where('granularity', 'day')->where('period_start', '>=', $since->toDateString());
            $simulated = (clone $obs)->where('is_simulated', true)->exists();
            $groups[] = ['service' => 'content', 'metrics' => [
                $m('posts_published', 'Posts published', PublishingDestination::query()->whereIn('content_item_id', $items)->where('status', PublishingDestination::PUBLISHED)->where('published_at', '>=', $since)->count(),
                    'posts', 'Posts AutoCanvas published to connected accounts in the period.', 'autocanvas', true),
                $m('impressions', 'Impressions', (clone $obs)->exists() ? (int) (clone $obs)->sum('value') : null, 'impressions',
                    'Times content was shown, as each network counts it. Networks count differently, so this isn\'t comparable with other figures.', $simulated ? 'simulated' : 'network'),
            ]];
        }
        if (ServiceRegistry::visible($ctx, 'whatsapp_number')) {
            $numbers = WaNumber::query()->where('workspace_id', $ws)->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))->pluck('id')->all();
            $conversations = WaConversation::query()->where('workspace_id', $ws)->whereIn('phone_number_id', $numbers);
            $simulated = config('whatsapp.provider') === 'simulated';
            $groups[] = ['service' => 'whatsapp', 'metrics' => [
                $m('business_delivered', 'Business messages delivered', WaMessage::query()->whereIn('conversation_id', (clone $conversations)->select('id'))->where('direction', 'out')->whereIn('status', ['delivered', 'read'])
                    ->whereIn('category', ['marketing', 'utility', 'authentication'])->where('occurred_at', '>=', $since)->count(),
                    'messages', 'Template messages your business started that WhatsApp reported as delivered.', $simulated ? 'simulated' : 'provider'),
                $m('conversations_started', 'Conversations started', (clone $conversations)->where('created_at', '>=', $since)->count(), 'conversations', 'New WhatsApp conversations recorded by AutoCanvas.', 'autocanvas', true),
            ]];
        }
        if (ServiceRegistry::visible($ctx, 'website')) {
            $projects = WebsiteProject::query()->where('workspace_id', $ws)->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))->pluck('id')->all();
            $groups[] = ['service' => 'website', 'metrics' => [
                $m('releases', 'Releases published', WebsiteRelease::query()->whereIn('project_id', $projects)->where('status', 'ready')->where('ready_at', '>=', $since)->count(), 'releases', 'Website releases that went live.', 'autocanvas', true),
                $m('form_submissions', 'Form submissions', WebsiteFormSubmission::query()->whereIn('project_id', $projects)->where('status', '!=', 'spam')->where('created_at', '>=', $since)->count(), 'submissions', 'Messages sent through site forms, excluding spam.', 'autocanvas', true),
            ]];
        }
        if (ServiceRegistry::visible($ctx, 'gbp_location')) {
            $locations = GbpLocation::query()->where('workspace_id', $ws)->where('managed', true)->where('verified', true)->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))->pluck('id')->all();
            $reviews = GbpReview::query()->whereIn('location_id', $locations)->where('reviewed_at', '>=', $since);
            $fixture = GbpConnection::query()->where('workspace_id', $ws)->value('provider') === 'fixture';
            $count = (clone $reviews)->count();
            $groups[] = ['service' => 'reviews', 'metrics' => [
                $m('reviews_received', 'Reviews received', $count, 'reviews', 'Reviews of managed, verified locations held by AutoCanvas. Reviews aren\'t a measure of every customer.', $fixture ? 'fixture' : 'provider'),
                $m('average_rating', 'Average rating', $count > 0 ? round((float) (clone $reviews)->avg('rating'), 2) : null, 'stars', 'Average star rating of those reviews.', $fixture ? 'fixture' : 'provider'),
                $m('replies_published', 'Replies published', GbpReply::query()->whereIn('location_id', $locations)->where('status', 'submitted')->where('moderation_state', 'APPROVED')->where('submitted_at', '>=', $since)->count(), 'replies', 'Replies sent from AutoCanvas that the provider published.', 'autocanvas', true),
            ]];
        }
        if (ServiceRegistry::visible($ctx, 'ugc_campaign')) {
            $campaigns = UgcCampaign::query()->where('workspace_id', $ws)->when($brandId !== null, fn ($q) => $q->where('brand_id', $brandId))->pluck('id')->all();
            $groups[] = ['service' => 'ugc', 'metrics' => [
                $m('deliverables_approved', 'Deliverables approved', UgcDeliverable::query()->whereIn('campaign_id', $campaigns)->where('status', 'approved')->where('decided_at', '>=', $since)->count(), 'deliverables', 'Creator deliverables your team approved.', 'autocanvas', true),
            ]];
        }

        return $groups;
    }

    /**
     * Plan entitlements with their use, and this month's estimated provider costs (only for people
     * who manage billing).
     *
     * @return array{plan: string, entitlements: list<array{key: string, label: string, limit: int|bool|null, used: int|null}>, costs: array<string, mixed>|null}
     */
    public function usage(WorkspaceContext $ctx): array
    {
        $ws = $ctx->workspace;
        $labels = (array) config('plans.labels');
        $limits = $this->entitlements->limits($ws);
        $counted = ['seats', 'brands', 'social_accounts', 'posts_per_month', 'active_workflows', 'client_workspaces'];
        $entitlements = [];
        foreach ($limits as $key => $limit) {
            $entitlements[] = ['key' => (string) $key, 'label' => (string) ($labels[$key]['label'] ?? $key), 'limit' => $limit, 'used' => in_array($key, $counted, true) ? $this->entitlements->used($ws, (string) $key) : null];
        }

        return ['plan' => $this->entitlements->planName($ws), 'entitlements' => $entitlements, 'costs' => $ctx->can('billing.manage') ? $this->costs($ws->id, now()) : null];
    }

    /** @return array{month: string, currency: string, placeholder: bool, total_micros: int, lines: list<array{service: string, provider: string, item: string, quantity: int, total_micros: int, simulated: bool}>} */
    public function costs(string $workspaceId, CarbonInterface $month): array
    {
        $rows = ProviderCost::query()->where('workspace_id', $workspaceId)->whereBetween('occurred_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])->get();
        $lines = [];
        foreach ($rows->groupBy(fn (ProviderCost $c): string => "{$c->service}|{$c->provider}|{$c->item}|".($c->simulated ? '1' : '0')) as $group) {
            $first = $group->first();
            if ($first === null) {
                continue;
            }
            $lines[] = ['service' => $first->service, 'provider' => $first->provider, 'item' => $first->item, 'quantity' => (int) $group->sum('quantity'),
                'total_micros' => (int) $group->sum(fn (ProviderCost $c): int => $c->quantity * $c->unit_cost_micros), 'simulated' => $first->simulated];
        }

        return ['month' => $month->format('Y-m'), 'currency' => (string) config('growth.costs.currency'), 'placeholder' => (bool) config('growth.costs.placeholder'),
            'total_micros' => array_sum(array_column($lines, 'total_micros')), 'lines' => $lines];
    }

    /** @return array{days: int, currency: string, placeholder: bool, estimated: bool, total_micros: int, lines: list<array{service: string, provider: string, item: string, quantity: int, total_micros: int, simulated: bool}>} */
    public function costsForPeriod(string $workspaceId, int $days): array
    {
        $rows = ProviderCost::query()->where('workspace_id', $workspaceId)->where('occurred_at', '>=', now()->subDays($days)->startOfDay())->get();
        $lines = [];
        foreach ($rows->groupBy(fn (ProviderCost $c): string => "{$c->service}|{$c->provider}|{$c->item}|".($c->simulated ? '1' : '0')) as $group) {
            $first = $group->first();
            if ($first === null) {
                continue;
            }
            $lines[] = [
                'service' => $first->service,
                'provider' => $first->provider,
                'item' => $first->item,
                'quantity' => (int) $group->sum('quantity'),
                'total_micros' => (int) $group->sum(fn (ProviderCost $c): int => $c->quantity * $c->unit_cost_micros),
                'simulated' => $first->simulated,
            ];
        }

        return [
            'days' => $days,
            'currency' => (string) config('growth.costs.currency'),
            'placeholder' => (bool) config('growth.costs.placeholder'),
            'estimated' => true,
            'total_micros' => array_sum(array_column($lines, 'total_micros')),
            'lines' => $lines,
        ];
    }
}
