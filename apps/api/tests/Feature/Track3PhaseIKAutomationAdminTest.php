<?php

declare(strict_types=1);

use App\Modules\Advertising\Domain\AdvertisingOptimizationRecommendation;
use App\Modules\Billing\Domain\Subscription;
use App\Modules\PlatformAdmin\Application\PlatformControls;
use App\Modules\PlatformAdmin\Domain\PlatformControl;

beforeEach(function (): void {
    config(['features.advertising' => true]);
    PlatformControls::flushCache();
});

it('enforces ad_automation_rules entitlement, forces approval on spend-increasing rules, and supports safe dry-run', function (): void {
    [$owner, $ws] = orgOwner();

    // Free plan has 0 ad_automation_rules
    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/rules", [
            'name' => 'Spike Guard',
            'scope' => 'workspace',
            'trigger' => 'spend_threshold',
            'action' => 'increase_budget',
        ])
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

    $rule = $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/rules", [
            'name' => 'Budget Escalation',
            'scope' => 'workspace',
            'trigger' => 'cpa_spike',
            'action' => 'increase_budget',
            'dry_run' => false,
        ])
        ->assertCreated()
        ->assertJsonPath('data.requires_approval', true);

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/rules/{$rule->json('data.id')}/dry-run")
        ->assertOk()
        ->assertJsonPath('data.dry_run', true)
        ->assertJsonPath('data.would_execute', false);
});

it('hard-blocks AI budget increase and limit removal recommendations and respects ads.pause_automation kill switch', function (): void {
    [$owner, $ws] = orgOwner();

    $rec = AdvertisingOptimizationRecommendation::query()->create([
        'workspace_id' => $ws->id,
        'provider' => 'meta',
        'action_type' => 'increase_budget',
        'title' => 'Increase budget 20%',
        'evidence' => 'Last 7d CPA improved 12% (hypothesis only).',
        'confidence' => 'medium',
        'risk' => 'high',
        'status' => 'pending',
    ]);

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/recommendations/{$rec->id}/execute")
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'advertising.ai_budget_increase_forbidden');

    expect($rec->fresh()?->status)->toBe('blocked');

    $safeRec = AdvertisingOptimizationRecommendation::query()->create([
        'workspace_id' => $ws->id,
        'provider' => 'google',
        'action_type' => 'flag_anomaly',
        'title' => 'Flag CTR drop',
        'evidence' => 'CTR dropped 18% vs prior 7d.',
        'confidence' => 'high',
        'risk' => 'low',
        'status' => 'pending',
    ]);

    PlatformControl::query()->create([
        'key' => 'ads.pause_automation',
        'category' => 'advertising',
        'value' => true,
        'description' => 'Pause automation',
        'reason' => 'Test kill switch',
    ]);
    PlatformControls::flushCache();

    $this->actingAs($owner)
        ->postJson("/api/v1/workspaces/{$ws->id}/advertising/recommendations/{$safeRec->id}/execute")
        ->assertStatus(503)
        ->assertJsonPath('error.code', 'advertising.kill_switch_active');
});

it('returns honest 8-point readiness matrix only to MFA-enabled platform operators (stealth 404 otherwise)', function (): void {
    [$owner] = orgOwner();
    $this->actingAs($owner)->getJson('/api/v1/admin/advertising/readiness')->assertNotFound();

    [$operator] = orgOwner(twoFactor: true);
    $operator->is_platform_operator = true;
    $operator->save();

    $res = $this->actingAs($operator)
        ->getJson('/api/v1/admin/advertising/readiness')
        ->assertOk()
        ->assertJsonCount(4, 'data');

    foreach ($res->json('data') as $row) {
        expect($row['code_implemented'])->toBeTrue()
            ->and($row['contract_tested'])->toBeTrue()
            ->and($row['production_verified'])->toBeFalse()
            ->and($row['live_account_verified'])->toBeFalse();
    }
});
