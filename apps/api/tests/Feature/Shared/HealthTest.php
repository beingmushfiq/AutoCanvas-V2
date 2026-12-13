<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('reports liveness without checking dependencies', function (): void {
    $this->getJson('/api/v1/health/live')
        ->assertOk()
        ->assertExactJson(['status' => 'ok'])
        ->assertHeader('X-Request-Id');
});

it('reports ready when the database and cache are available', function (): void {
    $this->getJson('/api/v1/health/ready')
        ->assertOk()
        ->assertExactJson(['status' => 'ok', 'checks' => ['database' => 'ok', 'cache' => 'ok', 'storage' => 'ok']])
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('returns 503 without leaking error details when the database is unavailable', function (): void {
    DB::shouldReceive('connection->select')->andThrow(new RuntimeException('SQLSTATE secret-host:3306 refused'));

    $response = $this->getJson('/api/v1/health/ready')
        ->assertStatus(503)
        ->assertExactJson(['status' => 'unavailable', 'checks' => ['database' => 'unavailable', 'cache' => 'ok', 'storage' => 'ok']]);

    expect($response->getContent())->not->toContain('secret-host');
});

it('returns 503 when the cache is unavailable', function (): void {
    Cache::shouldReceive('store')->andThrow(new RuntimeException('Connection refused'));

    $this->getJson('/api/v1/health/ready')
        ->assertStatus(503)
        ->assertJsonPath('checks.cache', 'unavailable')
        ->assertJsonPath('checks.database', 'ok');
});

it('returns 503 when media storage is unavailable', function (): void {
    $this->storage->available = false;

    $this->getJson('/api/v1/health/ready')->assertStatus(503)->assertJsonPath('checks.storage', 'unavailable');
});
