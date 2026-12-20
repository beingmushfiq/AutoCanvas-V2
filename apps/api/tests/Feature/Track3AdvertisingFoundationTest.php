<?php

declare(strict_types=1);

use App\Modules\Advertising\Application\AdvertisingCapabilityGuard;
use App\Modules\Advertising\Application\FinancialGuardrailsService;
use App\Modules\Advertising\Contracts\CapabilityState;
use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingAccountCapability;
use App\Modules\Advertising\Domain\AdvertisingAuditLog;
use App\Modules\Advertising\Domain\FxRate;
use App\Modules\Billing\Domain\Subscription;
use App\Modules\PlatformAdmin\Application\PlatformControls;
use App\Modules\PlatformAdmin\Domain\PlatformControl;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    config(['features.advertising' => true]);
    PlatformControls::flushCache();
});

it('lists all four official providers honestly as awaiting_credentials with pinned versions and zero simulated providers', function (): void {
    [$owner, $ws] = orgOwner();

    $res = $this->actingAs($owner)
        ->getJson("/api/v1/workspaces/{$ws->id}/advertising/providers")
        ->assertOk()
        ->assertJsonCount(4, 'data');

    $byKey = collect($res->json('data'))->keyBy('key');
    expect($byKey->keys()->all())->toBe(['meta', 'google', 'tiktok', 'linkedin'])
        ->and($byKey['meta']['api_version'])->toBe('v27.0')
        ->and($byKey['meta']['status'])->toBe('awaiting_credentials')
        ->and($byKey['meta']['configured'])->toBeFalse()
        ->and($byKey['google']['api_version'])->toBe('v26')
        ->and($byKey['google']['status'])->toBe('awaiting_credentials')
        ->and($byKey['tiktok']['api_version'])->toContain('Smart+')
        ->and($byKey['tiktok']['status'])->toBe('awaiting_credentials')
        ->and($byKey['linkedin']['api_version'])->toBe('202611')
        ->and($byKey['linkedin']['status'])->toBe('awaiting_credentials');
});

it('enforces ad_accounts entitlement on free plan and returns honest 503 when credentials are missing on paid plan', function (): void {
    [$owner, $ws] = orgOwner();

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/accounts/connect", ['provider' => 'meta'])
        ->assertStatus(402)
        ->assertJsonPath('error.code', 'plan.limit_reached');

    Subscription::query()->create([
        'workspace_id' => $ws->id,
        'gateway' => 'simulated',
        'plan_key' => 'creator',
        'interval' => 'month',
        'status' => 'active',
        'current_period_start' => now()->subDay(),
        'current_period_end' => now()->addMonth(),
        'auto_renew' => false,
    ]);

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/accounts/connect", ['provider' => 'meta'])
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'advertising.not_configured');
});

it('defaults guardrails to Level 1 and hard-blocks AI budget increases and limit removals across all levels 1-4', function (): void {
    [$owner, $ws] = orgOwner();

    $this->actingAs($owner)
        ->getJson("/api/v1/workspaces/{$ws->id}/advertising/guardrails")
        ->assertOk()
        ->assertJsonPath('data.0.autonomy_level', 1)
        ->assertJsonPath('data.0.max_budget_increase_pct', 0);

    $service = app(FinancialGuardrailsService::class);

    foreach ([1, 2, 3, 4] as $level) {
        $this->actingAs($owner)
            ->putJson("/api/v1/workspaces/{$ws->id}/advertising/guardrails", [
                'scope' => 'workspace',
                'scope_id' => $ws->id,
                'currency' => 'USD',
                'max_daily_spend_minor' => 50000,
                'max_budget_increase_pct' => 25,
                'warning_threshold_pct' => 80,
                'auto_pause_enabled' => true,
                'autonomy_level' => $level,
            ])
            ->assertOk()
            ->assertJsonPath('data.autonomy_level', $level);

        expect(fn () => $service->assertBudgetChangeAllowed(
            $ws,
            ['workspace' => $ws->id],
            'USD',
            10000,
            11000,
            'daily',
            true,
        ))->toThrow(ApiException::class);

        expect(fn () => $service->assertCanRemoveLimit(true))
            ->toThrow(ApiException::class);
    }

    // Currency mismatch is rejected.
    expect(fn () => $service->assertBudgetChangeAllowed(
        $ws,
        ['workspace' => $ws->id],
        'BDT',
        10000,
        11000,
        'daily',
        false,
    ))->toThrow(ApiException::class);

    // Human increase within cap and % limit succeeds; exceeding cap fails.
    $service->assertBudgetChangeAllowed($ws, ['workspace' => $ws->id], 'USD', 10000, 12000, 'daily', false);
    expect(fn () => $service->assertBudgetChangeAllowed(
        $ws,
        ['workspace' => $ws->id],
        'USD',
        10000,
        60000,
        'daily',
        false,
    ))->toThrow(ApiException::class);

    // Audit log entries are recorded and strictly append-only.
    $log = AdvertisingAuditLog::query()->where('workspace_id', $ws->id)->firstOrFail();
    expect(fn () => $log->update(['action' => 'tampered']))->toThrow(LogicException::class);
    expect(fn () => $log->delete())->toThrow(LogicException::class);
});

it('blocks mutations when operator kill switches are active while keeping read-only views available', function (): void {
    [$owner, $ws] = orgOwner();

    PlatformControl::query()->create([
        'key' => 'ads.read_only',
        'category' => 'advertising',
        'value' => true,
        'description' => 'Read only',
        'reason' => 'Incident test',
    ]);
    PlatformControls::flushCache();

    // Read-only routes still work.
    $this->actingAs($owner)
        ->getJson("/api/v1/workspaces/{$ws->id}/advertising/providers")
        ->assertOk()
        ->assertJsonPath('data.0.status', 'temporarily_disabled');

    // Guard blocks connect/mutate/campaign/budget/automation switches.
    $guard = app(AdvertisingCapabilityGuard::class);
    expect(fn () => $guard->ensureKillSwitchAllows('connect'))->toThrow(ApiException::class);
    expect(fn () => $guard->ensureKillSwitchAllows('budget.increase'))->toThrow(ApiException::class);
    expect(fn () => $guard->ensureKillSwitchAllows('automation'))->toThrow(ApiException::class);
    expect(fn () => $guard->ensureCapabilityAllowsWrite(CapabilityState::RequiresApproval, 'lead_sync.read', 'Pending approval'))
        ->toThrow(ApiException::class);

    // Connect endpoint returns 503 kill switch error.
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/accounts/connect", ['provider' => 'meta'])
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'advertising.kill_switch_active');
});

it('enforces RBAC separation of duties, serves stored FX rates and capabilities, and hides routes when flag is off', function (): void {
    [$owner, $ws] = orgOwner();
    $viewer = addMember($ws, ['viewer']);
    $editor = addMember($ws, ['editor']);

    $account = AdvertisingAccount::query()->create([
        'workspace_id' => $ws->id,
        'provider' => 'linkedin',
        'external_account_id' => 'urn:li:sponsoredAccount:123',
        'name' => 'Acme LinkedIn',
        'currency' => 'USD',
        'timezone' => 'UTC',
        'status' => 'active',
        'health' => 'healthy',
    ]);

    AdvertisingAccountCapability::query()->create([
        'workspace_id' => $ws->id,
        'account_id' => $account->id,
        'provider' => 'linkedin',
        'api_product' => 'lead_sync',
        'resource_type' => 'lead_form_responses',
        'operation' => 'read',
        'state' => CapabilityState::RequiresApproval->value,
        'required_permission' => 'r_marketing_leadgen_automation',
        'api_version' => '202611',
        'restriction_reason' => 'Separate Standard-tier Lead Sync approval required.',
        'verified_at' => now(),
    ]);

    FxRate::query()->create([
        'base_currency' => 'USD',
        'quote_currency' => 'BDT',
        'rate_decimal' => '120.50000000',
        'source' => 'Bangladesh Bank Reference',
        'as_of_at' => Carbon::parse('2026-12-20T12:00:00Z'),
    ]);

    // Viewer can read providers & FX rates, cannot connect accounts or manage guardrails.
    $this->actingAs($viewer)->getJson("/api/v1/workspaces/{$ws->id}/advertising/providers")->assertOk();
    $this->actingAs($viewer)->getJson("/api/v1/workspaces/{$ws->id}/advertising/fx-rates")
        ->assertOk()
        ->assertJsonPath('data.0.source', 'Bangladesh Bank Reference');
    $this->actingAs($viewer)->getJson("/api/v1/workspaces/{$ws->id}/advertising/accounts")->assertForbidden();
    $this->actingAs($viewer)->putJson("/api/v1/workspaces/{$ws->id}/advertising/guardrails", [
        'scope' => 'workspace', 'scope_id' => $ws->id, 'currency' => 'USD', 'autonomy_level' => 1,
    ])->assertForbidden();

    // Editor cannot manage guardrails or connect accounts (separation of duties).
    $this->actingAs($editor)->getJson("/api/v1/workspaces/{$ws->id}/advertising/accounts")->assertOk();
    $this->actingAs($editor)->postJson("/api/v1/workspaces/{$ws->id}/advertising/accounts/connect", ['provider' => 'meta'])->assertForbidden();
    $this->actingAs($editor)->putJson("/api/v1/workspaces/{$ws->id}/advertising/guardrails", [
        'scope' => 'workspace', 'scope_id' => $ws->id, 'currency' => 'USD', 'autonomy_level' => 2,
    ])->assertForbidden();

    // Owner sees verified LinkedIn Lead Sync capability.
    $this->actingAs($owner)
        ->getJson("/api/v1/workspaces/{$ws->id}/advertising/accounts/{$account->id}/capabilities")
        ->assertOk()
        ->assertJsonPath('data.0.state', 'REQUIRES_APPROVAL');

    // Feature flag off hides all routes with 404.
    config(['features.advertising' => false]);
    $this->actingAs($owner)->getJson("/api/v1/workspaces/{$ws->id}/advertising/providers")->assertNotFound();
});
