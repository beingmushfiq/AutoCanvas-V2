<?php

declare(strict_types=1);

use App\Modules\Identity\Domain\User;
use App\Modules\PlatformAdmin\Domain\PlatformAuditLog;
use App\Shared\Features\RequireFeature;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Cache::flush();
    [$this->owner, $this->ws] = orgOwner(name: 'Tenant A');
});

dataset('admin endpoints', [
    'health' => ['GET', '/api/v1/admin/health'],
    'controls list' => ['GET', '/api/v1/admin/controls'],
    'controls update' => ['PUT', '/api/v1/admin/controls/ads.read_only'],
    'tenants list' => ['GET', '/api/v1/admin/tenants'],
    'providers list' => ['GET', '/api/v1/admin/providers'],
    'audit logs' => ['GET', '/api/v1/admin/audit-logs'],
]);

it('hides every /admin endpoint as 404 from non-operators (stealth boundary)', function (string $method, string $url): void {
    $this->actingAs($this->owner)
        ->json($method, $url, ['value' => true, 'reason' => 'Unauthorized attempt'])
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
})->with('admin endpoints');

it('requires confirmed TOTP 2FA for platform operators on every /admin endpoint', function (string $method, string $url): void {
    $op = User::factory()->create(['two_factor_secret' => null, 'two_factor_confirmed_at' => null]);
    $op->forceFill(['is_platform_operator' => true])->save();

    $this->actingAs($op)
        ->json($method, $url, ['value' => true, 'reason' => 'Missing MFA attempt'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'mfa.required');
})->with('admin endpoints');

it('blocks mass-assignment privilege escalation on PATCH /me', function (): void {
    $this->actingAs($this->owner)->patchJson('/api/v1/me', [
        'name' => 'Still User',
        'is_platform_operator' => true,
    ])->assertOk()->assertJsonPath('data.is_platform_operator', false);

    expect($this->owner->refresh()->isPlatformOperator())->toBeFalse();
});

it('grants and revokes operator access via CLI only and records append-only audit logs', function (): void {
    $user = User::factory()->create();
    Artisan::call('operator:grant', ['email' => $user->email]);
    expect($user->refresh()->isPlatformOperator())->toBeTrue();

    $log = PlatformAuditLog::query()->where('action', 'operator.granted')->firstOrFail();
    expect(fn () => $log->update(['reason' => 'Tampered']))->toThrow(LogicException::class);
    expect(fn () => $log->delete())->toThrow(LogicException::class);

    Artisan::call('operator:revoke', ['email' => $user->email]);
    expect($user->refresh()->isPlatformOperator())->toBeFalse();
});

it('allows an MFA-verified operator to inspect health, toggle runtime controls/feature overrides, manage support grants, and view providers without leaking secrets', function (): void {
    $op = User::factory()->create([
        'two_factor_secret' => encrypt('SECRETBASE32KEY'),
        'two_factor_confirmed_at' => now(),
    ]);
    $op->forceFill(['is_platform_operator' => true])->save();

    $this->actingAs($op);
    $this->getJson('/api/v1/admin/health')->assertOk()
        ->assertJsonStructure(['data' => ['env', 'status', 'checks', 'queue', 'scheduler', 'failed_jobs', 'counts']]);

    // Toggle a runtime feature override and verify RequireFeature reflects it immediately.
    config(['features.ugc' => true]);
    expect(RequireFeature::enabled('ugc'))->toBeTrue();
    $this->putJson('/api/v1/admin/controls/feature.ugc', [
        'value' => false,
        'reason' => 'Emergency pause during incident triage',
    ])->assertOk()->assertJsonPath('data.value', false);
    expect(RequireFeature::enabled('ugc'))->toBeFalse();

    // Toggle an Advertising kill switch.
    $this->putJson('/api/v1/admin/controls/ads.pause_budget_increases', [
        'value' => true,
        'reason' => 'Rehearsing Track 3 emergency stop',
    ])->assertOk()->assertJsonPath('data.value', true);

    // Tenants list exposes metadata only — no tokens/secrets/credentials.
    $tenants = $this->getJson('/api/v1/admin/tenants')->assertOk()->json('data');
    expect($tenants)->toBeArray()->and(collect($tenants)->pluck('id')->all())->toContain($this->ws->id);
    expect(json_encode($tenants))->not->toContain('password')->not->toContain('two_factor_secret');

    // Time-bounded support access grant and revoke.
    $grantId = $this->postJson("/api/v1/admin/tenants/{$this->ws->id}/support-access", [
        'reason' => 'Investigating failed webhook delivery',
        'scope' => 'diagnostics',
        'duration_minutes' => 60,
    ])->assertCreated()->json('data.id');
    $this->deleteJson("/api/v1/admin/support-access/{$grantId}")->assertNoContent();

    // Honest provider readiness statuses.
    $providers = collect($this->getJson('/api/v1/admin/providers')->assertOk()->json('data'))->keyBy('key');
    expect($providers['meta']['status'])->toBe('awaiting_implementation')
        ->and($providers['gbp']['status'])->toBe('policy_gated');

    // All operator mutations appear in the append-only audit log.
    $actions = collect($this->getJson('/api/v1/admin/audit-logs')->assertOk()->json('data'))->pluck('action')->all();
    expect($actions)->toContain('platform.control_updated', 'support_access.granted', 'support_access.revoked');
});
