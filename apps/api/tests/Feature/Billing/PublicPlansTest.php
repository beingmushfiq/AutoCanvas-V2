<?php

declare(strict_types=1);

it('lists the public plans without signing in', function (): void {
    $data = $this->getJson('/api/v1/public/plans')->assertOk()->json('data');

    expect(array_column($data['plans'], 'key'))->toBe(['free', 'creator', 'pro', 'agency'])
        ->and($data['currencies'])->toBe(['USD', 'BDT'])
        ->and($data['plans'][2]['prices_bdt'])->toBe(['month' => 490000, 'year' => 4900000])
        ->and($data['plans'][3]['entitlements']['white_label'])->toBeTrue();
});

it('exposes nothing about workspaces or payment gateways', function (): void {
    [, $ws] = orgOwner();
    subscribe($ws, 'pro');

    $data = $this->getJson('/api/v1/public/plans')->assertOk()->json('data');

    expect($data)->not->toHaveKeys(['gateways', 'credit_packs'])
        ->and($data['plans'][0])->toHaveKeys(['key', 'name', 'description', 'placeholder', 'prices', 'prices_bdt', 'entitlements'])
        ->and($data['plans'][0])->not->toHaveKeys(['current', 'stripe_prices']);
});

it('leaves out plans that are not public', function (): void {
    config(['plans.plans.creator.public' => false]);

    $keys = array_column($this->getJson('/api/v1/public/plans')->assertOk()->json('data.plans'), 'key');

    expect($keys)->not->toContain('creator');
});

it('is rate limited', function (): void {
    foreach (range(1, 60) as $_) {
        $this->getJson('/api/v1/public/plans')->assertOk();
    }
    $this->getJson('/api/v1/public/plans')->assertStatus(429);
});
