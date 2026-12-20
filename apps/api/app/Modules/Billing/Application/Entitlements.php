<?php

declare(strict_types=1);

namespace App\Modules\Billing\Application;

use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingRule;
use App\Modules\Automation\Domain\Workflow;
use App\Modules\Billing\Domain\Subscription;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Domain\Invitation;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Shared\Http\Errors\ApiException;
use Carbon\CarbonInterface;

/**
 * The one place that knows what a workspace may do (BILLING.md §2). Plans and limits come from
 * config/plans.php; features call ensure() before creating something that counts.
 *
 * A client workspace gets the limits its agency allotted, for as long as the agency's own plan
 * includes client workspaces; otherwise it falls back to the free plan.
 */
final class Entitlements
{
    /** Keys an agency allots to each client explicitly. */
    public const ALLOTTED = ['seats', 'brands', 'social_accounts', 'monthly_ai_credits'];

    /**
     * A plan from config/plans.php, read defensively into a fixed shape.
     *
     * @return array{key: string, name: string, description: string, public: bool, placeholder: bool, prices: array{month: int, year: int}, prices_bdt: array{month: int, year: int}, stripe_prices: array{month: string|null, year: string|null}, entitlements: array<string, int|bool|null>, client_caps: array<string, int>}
     */
    public static function planConfig(string $key): array
    {
        $plan = config("plans.plans.{$key}");
        if (! is_array($plan)) {
            throw new ApiException('billing.unknown_plan', 'That plan does not exist.', 422, ['fields' => ['plan' => ['Choose one of the listed plans.']]]);
        }
        $prices = is_array($plan['prices'] ?? null) ? $plan['prices'] : [];
        $pricesBdt = is_array($plan['prices_bdt'] ?? null) ? $plan['prices_bdt'] : [];
        $stripe = is_array($plan['stripe_prices'] ?? null) ? $plan['stripe_prices'] : [];
        $limits = [];
        foreach (is_array($plan['entitlements'] ?? null) ? $plan['entitlements'] : [] as $k => $v) {
            $limits[(string) $k] = is_bool($v) || $v === null ? $v : (int) $v;
        }
        $caps = [];
        foreach (is_array($plan['client_caps'] ?? null) ? $plan['client_caps'] : [] as $k => $v) {
            $caps[(string) $k] = (int) $v;
        }

        return [
            'key' => $key,
            'name' => (string) ($plan['name'] ?? $key),
            'description' => (string) ($plan['description'] ?? ''),
            'public' => (bool) ($plan['public'] ?? false),
            'placeholder' => (bool) ($plan['placeholder'] ?? true),
            'prices' => ['month' => (int) ($prices['month'] ?? 0), 'year' => (int) ($prices['year'] ?? 0)],
            'prices_bdt' => ['month' => (int) ($pricesBdt['month'] ?? 0), 'year' => (int) ($pricesBdt['year'] ?? 0)],
            'stripe_prices' => ['month' => is_string($stripe['month'] ?? null) ? $stripe['month'] : null, 'year' => is_string($stripe['year'] ?? null) ? $stripe['year'] : null],
            'entitlements' => $limits,
            'client_caps' => $caps,
        ];
    }

    /** @return list<string> */
    public static function planKeys(): array
    {
        $plans = config('plans.plans');

        return is_array($plans) ? array_map('strval', array_keys($plans)) : [];
    }

    public function subscription(Workspace $workspace): ?Subscription
    {
        return Subscription::query()->where('workspace_id', $workspace->id)->first();
    }

    /** The plan whose limits apply right now. */
    public function planKey(Workspace $workspace): string
    {
        if ($workspace->parent_workspace_id !== null) {
            return 'client';
        }
        $subscription = $this->subscription($workspace);

        return $subscription && $subscription->isLive() ? $subscription->plan_key : (string) config('plans.default');
    }

    /** @return array<string, int|bool|null> */
    public function limits(Workspace $workspace): array
    {
        if ($workspace->parent_workspace_id !== null) {
            $parent = $workspace->parent;
            $parentLimits = $parent ? $this->limits($parent) : [];
            if (! $parent || (int) ($parentLimits['client_workspaces'] ?? 0) === 0) {
                return self::planConfig((string) config('plans.default'))['entitlements'];
            }
            $allotted = $workspace->client_limits ?? [];
            $limits = $parentLimits;
            foreach (self::ALLOTTED as $key) {
                $limits[$key] = (int) ($allotted[$key] ?? 0);
            }

            return ['client_workspaces' => 0, 'client_ai_credits' => 0, 'white_label' => false] + $limits;
        }

        return self::planConfig($this->planKey($workspace))['entitlements'];
    }

    public function limit(Workspace $workspace, string $key): int|bool|null
    {
        return $this->limits($workspace)[$key] ?? null;
    }

    public function allows(Workspace $workspace, string $feature): bool
    {
        return $this->limit($workspace, $feature) === true;
    }

    /** How much of each counted limit is in use. */
    public function used(Workspace $workspace, string $key, ?CarbonInterface $month = null): int
    {
        $ws = $workspace->id;

        return match ($key) {
            'seats' => WorkspaceMembership::query()->where('workspace_id', $ws)->where('status', MembershipStatus::Active)->whereDoesntHave('roles', fn ($q) => $q->where('key', 'creator'))->count()
                + Invitation::query()->where('workspace_id', $ws)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->whereDoesntHave('role', fn ($q) => $q->where('key', 'creator'))->count(),
            'brands' => Brand::query()->where('workspace_id', $ws)->where('status', 'active')->count(),
            'social_accounts' => SocialAccount::query()->where('workspace_id', $ws)->where('status', 'active')->count(),
            'ad_accounts' => AdvertisingAccount::query()->where('workspace_id', $ws)->where('status', '!=', 'disconnected')->count(),
            'ad_automation_rules' => AdvertisingRule::query()->where('workspace_id', $ws)->count(),
            'posts_per_month' => PublishingDestination::query()->where('workspace_id', $ws)->where('status', '!=', PublishingDestination::CANCELLED)
                ->whereBetween('scheduled_at', [($month ?? now())->copy()->startOfMonth(), ($month ?? now())->copy()->endOfMonth()])->count(),
            'active_workflows' => Workflow::query()->where('workspace_id', $ws)->where('status', 'active')->count(),
            'client_workspaces' => Workspace::query()->where('parent_workspace_id', $ws)->count(),
            'client_ai_credits' => (int) Workspace::query()->where('parent_workspace_id', $ws)->get()->sum(fn (Workspace $c): int => (int) ($c->client_limits['monthly_ai_credits'] ?? 0)),
            default => 0,
        };
    }

    /**
     * Throws 402 plan.limit_reached when adding $adding more would go over the limit, naming the
     * limit and what to do next (BILLING.md §2: never silently drop or exceed).
     */
    public function ensure(Workspace $workspace, string $key, int $adding = 1, ?CarbonInterface $month = null, int $alreadyCounted = 0): void
    {
        $limit = $this->limit($workspace, $key);
        if ($limit === null || $limit === true) {
            return;
        }
        $meta = (array) config("plans.labels.{$key}");
        $plan = $this->planName($workspace);
        if ($limit === false) {
            throw new ApiException('plan.limit_reached', "{$meta['label']} isn't included in the {$plan} plan. {$meta['next']}", 402, [
                'entitlement' => $key, 'limit' => 0, 'used' => 0, 'plan' => $this->planKey($workspace),
            ]);
        }
        $used = $this->used($workspace, $key, $month) - $alreadyCounted;
        if ($used + $adding > $limit) {
            throw new ApiException('plan.limit_reached', "The {$plan} plan includes {$limit} {$meta['unit']} ({$meta['label']}), and this workspace has {$used}. {$meta['next']}", 402, [
                'entitlement' => $key, 'limit' => $limit, 'used' => $used, 'plan' => $this->planKey($workspace),
            ]);
        }
    }

    public function planName(Workspace $workspace): string
    {
        $key = $this->planKey($workspace);

        return $key === 'client' ? 'client workspace' : self::planConfig($key)['name'];
    }
}
