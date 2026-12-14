<?php

declare(strict_types=1);

namespace App\Modules\Billing\Application;

use App\Modules\Billing\Domain\CreditLedgerEntry;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Credits for managed AI (BILLING.md §3–§7). Every change is an append-only entry with a unique
 * idempotency key, written inside a transaction that locks the workspace row, so concurrent jobs
 * can't consume the same credits and a repeated request can't charge twice.
 */
final class CreditLedger
{
    public function balance(Workspace $workspace): int
    {
        return (int) CreditLedgerEntry::query()->where('workspace_id', $workspace->id)->sum('credits');
    }

    /** Grants this month's allowance (expiring last month's unused trial credits) if not done yet. */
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
            $remaining = $this->balance($workspace);
            if ($remaining > 0) {
                $this->append($workspace, 'expiry', -$remaining, "expiry:{$workspace->id}:{$period}", ['note' => 'Unused trial credits from last month expired']);
            }
            $this->append($workspace, 'grant', (int) config('billing.monthly_allowance'), "grant:{$workspace->id}:{$period}", ['note' => 'Monthly trial allowance']);
        });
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
                throw new ApiException('billing.insufficient_credits', "This needs up to {$credits} credits, but the workspace has {$balance} left this month.", 402, [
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
