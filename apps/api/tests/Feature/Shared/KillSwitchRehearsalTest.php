<?php

declare(strict_types=1);

use App\Shared\Features\RequireFeature;

/**
 * Kill-switch rehearsal (DEVELOPMENT_PLAN Stage 12). Each growth service hides behind a feature
 * flag; turning a flag off must make its whole surface answer 404, as if the service were never
 * deployed. The incident case is the whole point: with every switch off at once, the compliance
 * and operational surface — workspace management, data export, health — must still answer, so an
 * operator can run an export or read health while the product is dark.
 */
beforeEach(function (): void {
    [$this->owner, $this->workspace] = orgOwner(name: 'Switchboard');
    $this->base = "/api/v1/workspaces/{$this->workspace->id}";
});

/** feature => a representative GET route that lives entirely behind its flag. */
dataset('flagged services', [
    'ugc' => ['ugc', '/ugc/catalog'],
    'whatsapp' => ['whatsapp', '/whatsapp'],
    'website' => ['website', '/websites'],
    'gbp' => ['gbp', '/local-presence'],
    'growth' => ['growth', '/growth/map'],
]);

it('answers 404 for a service while its switch is off, and serves it while on', function (string $feature, string $path): void {
    config(["features.{$feature}" => false]);
    $this->actingAs($this->owner)->getJson($this->base.$path)
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');

    config(["features.{$feature}" => true]);
    expect($this->actingAs($this->owner)->getJson($this->base.$path)->status())->not->toBe(404);
})->with('flagged services');

it('keeps compliance and operational endpoints alive with every switch off', function (): void {
    foreach (array_keys(config('features')) as $flag) {
        config(["features.{$flag}" => false]);
    }
    expect(RequireFeature::all())->toBe([]);

    // Workspace management still works, and advertises no enabled services.
    $this->actingAs($this->owner)->getJson($this->base)
        ->assertOk()
        ->assertJsonPath('data.features', []);

    // Right-to-erasure export stays reachable during a full kill.
    $this->actingAs($this->owner)->getJson($this->base.'/privacy/export')->assertOk();

    // Health and readiness never sit behind a feature flag.
    $this->getJson('/api/v1/health/live')->assertOk();
    $this->getJson('/api/v1/health/ready')->assertOk();
});
