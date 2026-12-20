<?php

declare(strict_types=1);

namespace App\Modules\Billing\Application;

use App\Modules\Billing\Domain\CreditLedgerEntry;
use App\Modules\Billing\Notifications\LowCreditsNotification;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Application\PermissionCatalog;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Credits for managed AI (BILLING.md §3–§7). Every change is an append-only entry with a unique
 * idempotency key, written inside a transaction that locks the workspace row, so concurrent jobs
 * can't consume the same credits and a repeated request can't charge twice.
 *
 * Two kinds of credit: the plan's monthly allowance (used first; what's left expires at the end of
 * the month) and purchased credits (used after the allowance; never expire).
 */
final class CreditLedger
{
    public function __construct(private readonly Entitlements $entitlements) {}

    public function balance(Workspace $workspace): int
    {
        return (int) CreditLedgerEntry::query()->where('workspace_id', $workspace->id)->sum('credits');
    }

    /** Grants this month's plan allowance (expiring last month's unused allowance) if not done yet. */
    public function ensureMonthlyAllowance(Workspace $workspace): void
    {
        $period = now()->utc()->format('Y-m');
        if (CreditLedgerEntry::query()->where('idempotency_key', "grant:{$workspace->id}:{$period}")->exists()) {
            return;
        }
        $this->locked($workspace, function () use ($workspace, $period): void {
            if (CreditLedgerEntry::query()->where('idempotency_key', "grant:{$workspace->id}:{$period}")->exists()) {
                return;
            }
            $expiring = $this->unusedAllowance($workspace);
            if ($expiring > 0) {
                $this->append($workspace, 'expiry', -$expiring, "expiry:{$workspace->id}:{$period}", ['note' => 'Unused monthly allowance from last month expired']);
            }
            $this->append($workspace, 'grant', $this->monthlyAllowance($workspace), "grant:{$workspace->id}:{$period}", [
                'note' => ucfirst($this->entitlements->planName($workspace)).' plan monthly allowance',
            ]);
        });
    }

    /** After an upgrade, tops this month's allowance up to the new plan's amount (never down). */
    public function topUpAllowance(Workspace $workspace): void
    {
        $this->ensureMonthlyAllowance($workspace);
        $this->locked($workspace, function () use ($workspace): void {
            $period = now()->utc()->format('Y-m');
            $granted = (int) CreditLedgerEntry::query()->where('workspace_id', $workspace->id)->where('period', $period)->where('entry_type', 'grant')->sum('credits');
            $target = $this->monthlyAllowance($workspace);
            if ($target > $granted) {
                $this->append($workspace, 'grant', $target - $granted, "grant:{$workspace->id}:{$period}:to:{$target}", [
                    'note' => ucfirst($this->entitlements->planName($workspace)).' plan allowance top-up',
                ]);
            }
        });
    }

    /** Adds purchased credits, once per purchase key. */
    public function purchase(Workspace $workspace, int $credits, string $key, string $note): void
    {
        $this->locked($workspace, function () use ($workspace, $credits, $key, $note): void {
            $this->append($workspace, 'purchase', $credits, $key, ['note' => $note]);
        });
    }

    public function monthlyAllowance(Workspace $workspace): int
    {
        return max(0, (int) $this->entitlements->limit($workspace, 'monthly_ai_credits'));
    }

    /** Allowance left this month (never more than the balance). */
    public function allowanceLeft(Workspace $workspace): int
    {
        return $this->allowanceLeftIn($workspace, now()->utc()->format('Y-m'));
    }

    /** Purchased credits still available. */
    public function purchasedBalance(Workspace $workspace): int
    {
        return max(0, $this->balance($workspace) - $this->allowanceLeft($workspace));
    }

    /**
     * Holds credits for a job before it runs. Throws 402 when the balance can't cover the estimate.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function reserve(Workspace $workspace, int $credits, string $key, array $attributes = []): void
    {
        $this->ensureMonthlyAllowance($workspace);
        $this->locked($workspace, function () use ($workspace, $credits, $key, $attributes): void {
            if (CreditLedgerEntry::query()->where('idempotency_key', $key)->exists()) {
                return; // already reserved
            }
            $balance = $this->balance($workspace);
            if ($balance < $credits) {
                throw new ApiException('billing.insufficient_credits', "This needs up to {$credits} credits, but the workspace has {$balance} left. Buy more credits or upgrade the plan.", 402, [
                    'required' => $credits, 'balance' => $balance,
                ]);
            }
            $this->append($workspace, 'reservation', -$credits, $key, $attributes);
        });
    }

    /**
     * Ends a reservation: returns the held credits and charges the actual amount (possibly zero).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function settle(Workspace $workspace, string $jobId, int $reserved, int $actual, array $attributes = []): void
    {
        $this->locked($workspace, function () use ($workspace, $jobId, $reserved, $actual, $attributes): void {
            if ($reserved > 0) {
                $this->append($workspace, 'release', $reserved, "release:{$jobId}", $attributes);
            }
            if ($actual > 0) {
                $this->append($workspace, 'charge', -$actual, "charge:{$jobId}", $attributes);
            }
        });
        if ($actual > 0) {
            $this->maybeAlertLowCredits($workspace);
        }
    }

    /** Sends at most one low-credit alert per calendar month (UTC) to billing/workspace managers. */
    private function maybeAlertLowCredits(Workspace $workspace): void
    {
        $fresh = Workspace::query()->find($workspace->id);
        $threshold = $fresh?->low_credit_threshold;
        if ($fresh === null || $threshold === null || $threshold <= 0) {
            return;
        }
        $period = now()->utc()->format('Y-m');
        if ($fresh->low_credit_alerted_period === $period) {
            return;
        }
        $balance = $this->balance($fresh);
        if ($balance > $threshold) {
            return;
        }
        $claimed = Workspace::query()
            ->whereKey($fresh->id)
            ->where(fn ($q) => $q->whereNull('low_credit_alerted_period')->orWhere('low_credit_alerted_period', '!=', $period))
            ->update(['low_credit_alerted_period' => $period]);
        if ($claimed === 0) {
            return;
        }
        $recipients = $fresh->memberships()
            ->with(['user', 'roles.permissions'])
            ->where('status', 'active')
            ->get()
            ->filter(fn ($m): bool => $m->hasRole(PermissionCatalog::OWNER) || in_array('billing.manage', $m->permissionKeys(), true) || in_array('workspace.manage', $m->permissionKeys(), true))
            ->pluck('user')
            ->filter(fn ($u): bool => $u instanceof User)
            ->unique('id');
        foreach ($recipients as $user) {
            $user->notify(new LowCreditsNotification($fresh, $balance, $threshold));
        }
    }

    /**
     * Records usage that isn't charged (bring-your-own-key), so totals still reconcile.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function recordUsage(Workspace $workspace, string $jobId, array $attributes): void
    {
        $this->locked($workspace, function () use ($workspace, $jobId, $attributes): void {
            $this->append($workspace, 'usage', 0, "usage:{$jobId}", $attributes);
        });
    }

    /** Allowance left from the most recent month that had a grant. */
    private function unusedAllowance(Workspace $workspace): int
    {
        $last = CreditLedgerEntry::query()->where('workspace_id', $workspace->id)->where('entry_type', 'grant')->orderByDesc('created_at')->value('period');

        return is_string($last) ? $this->allowanceLeftIn($workspace, $last) : 0;
    }

    /** Granted minus net use in that period (use draws on the allowance first), capped by the balance. */
    private function allowanceLeftIn(Workspace $workspace, string $period): int
    {
        $granted = (int) CreditLedgerEntry::query()->where('workspace_id', $workspace->id)->where('period', $period)->where('entry_type', 'grant')->sum('credits');
        $used = -(int) CreditLedgerEntry::query()->where('workspace_id', $workspace->id)->where('period', $period)
            ->whereIn('entry_type', ['reservation', 'release', 'charge'])->sum('credits');

        return min(max(0, $this->balance($workspace)), max(0, $granted - $used));
    }

    /** @param array<string, mixed> $attributes */
    private function append(Workspace $workspace, string $type, int $credits, string $key, array $attributes): void
    {
        if (CreditLedgerEntry::query()->where('idempotency_key', $key)->exists()) {
            return;
        }
        CreditLedgerEntry::query()->create($attributes + [
            'workspace_id' => $workspace->id,
            'entry_type' => $type,
            'credits' => $credits,
            'balance_after' => $this->balance($workspace) + $credits,
            'period' => now()->utc()->format('Y-m'),
            'idempotency_key' => $key,
            'created_at' => now(),
        ]);
    }

    private function locked(Workspace $workspace, Closure $callback): void
    {
        DB::transaction(function () use ($workspace, $callback): void {
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->first();
            $callback();
        });
    }

    public static function creditsFor(int $usdMicros): int
    {
        return (int) ceil($usdMicros / max(1, (int) config('billing.credit_usd_micros')));
    }
}
