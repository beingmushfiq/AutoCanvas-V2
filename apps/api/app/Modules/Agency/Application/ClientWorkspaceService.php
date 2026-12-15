<?php

declare(strict_types=1);

namespace App\Modules\Agency\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Application\CreditLedger;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Application\WorkspaceProvisioner;
use App\Modules\Tenancy\Domain\Organization;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceType;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Agencies manage client workspaces and pay for them (BILLING.md §8). Each client gets limits the
 * agency sets explicitly; nothing is pooled behind the scenes. Releasing a client hands the
 * workspace over intact, on its own free plan, rather than deleting anything.
 */
final class ClientWorkspaceService
{
    public function __construct(
        private readonly Entitlements $entitlements,
        private readonly WorkspaceProvisioner $provisioner,
        private readonly CreditLedger $ledger,
        private readonly AuditLog $audit,
    ) {}

    /** @param array<string, int> $limits */
    public function create(WorkspaceContext $ctx, string $name, array $limits, ?string $timezone): Workspace
    {
        $agency = $ctx->workspace;
        if ($agency->parent_workspace_id !== null || $agency->type !== WorkspaceType::Organization) {
            throw new ApiException('agency.not_an_agency', 'Client workspaces can be created from an organization workspace.', 409);
        }

        return DB::transaction(function () use ($ctx, $agency, $name, $limits, $timezone): Workspace {
            Workspace::query()->whereKey($agency->id)->lockForUpdate()->first();
            $this->entitlements->ensure($agency, 'client_workspaces');
            $limits = $this->validLimits($agency, $limits);
            $this->entitlements->ensure($agency, 'client_ai_credits', $limits['monthly_ai_credits']);

            $client = $this->provisioner->createClient($ctx->user, $agency, $name, $limits, $timezone);
            $this->audit->record('agency.client_created', $agency, $client, ['name' => $name, 'limits' => $limits], $ctx->user);

            return $client;
        });
    }

    /** @param array<string, int> $limits */
    public function updateLimits(WorkspaceContext $ctx, Workspace $client, array $limits): Workspace
    {
        $agency = $ctx->workspace;
        DB::transaction(function () use ($ctx, $agency, $client, $limits): void {
            Workspace::query()->whereKey($agency->id)->lockForUpdate()->first();
            $limits = $this->validLimits($agency, $limits);
            $current = (int) ($client->client_limits['monthly_ai_credits'] ?? 0);
            $this->entitlements->ensure($agency, 'client_ai_credits', $limits['monthly_ai_credits'], alreadyCounted: $current);
            $before = $client->client_limits;
            $client->forceFill(['client_limits' => $limits])->save();
            $this->audit->record('agency.client_limits_changed', $agency, $client, ['from' => $before, 'to' => $limits], $ctx->user);
        });
        $this->ledger->topUpAllowance($client);

        return $client;
    }

    public function release(WorkspaceContext $ctx, Workspace $client): Workspace
    {
        DB::transaction(function () use ($ctx, $client): void {
            $organization = Organization::query()->create(['name' => $client->name, 'slug' => Str::slug($client->name).'-'.Str::lower(Str::random(6))]);
            $client->forceFill(['parent_workspace_id' => null, 'client_limits' => null, 'type' => WorkspaceType::Organization, 'organization_id' => $organization->id])->save();
            $this->audit->record('agency.client_released', $ctx->workspace, $client, ['name' => $client->name], $ctx->user);
            $this->audit->record('agency.released_from_agency', $client, $client, ['agency' => $ctx->workspace->name], $ctx->user);
        });

        return $client;
    }

    /** @return array<string, array{limit: int, used: int}> */
    public function usage(Workspace $client): array
    {
        $rows = [];
        foreach (Entitlements::ALLOTTED as $key) {
            $rows[$key] = [
                'limit' => (int) ($client->client_limits[$key] ?? 0),
                'used' => $key === 'monthly_ai_credits' ? max(0, $this->ledger->monthlyAllowance($client) - $this->ledger->allowanceLeft($client)) : $this->entitlements->used($client, $key),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, int>  $limits
     * @return array<string, int>
     */
    private function validLimits(Workspace $agency, array $limits): array
    {
        $plan = $this->entitlements->planKey($agency);
        $caps = $plan === 'client' ? [] : Entitlements::planConfig($plan)['client_caps'];
        $clean = [];
        $errors = [];
        foreach (Entitlements::ALLOTTED as $key) {
            $value = $limits[$key] ?? null;
            $cap = $caps[$key] ?? 0;
            if (! is_int($value) || $value < ($key === 'seats' ? 1 : 0)) {
                $errors["limits.{$key}"][] = $key === 'seats' ? 'Allow at least one member.' : 'Enter zero or more.';
            } elseif ($value > $cap) {
                $errors["limits.{$key}"][] = "Your plan allows up to {$cap} per client.";
            } else {
                $clean[$key] = $value;
            }
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'Some limits are outside what your plan allows.', 422, ['fields' => $errors]);
        }

        return $clean;
    }
}
