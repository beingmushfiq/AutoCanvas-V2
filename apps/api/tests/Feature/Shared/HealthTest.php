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
        ->assertExactJson(['status' => 'ok', 'checks' => ['database' => 'ok', 'cache' => 'ok', 'storage' => 'ok', 'queue' => 'ok']])
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('returns 503 without leaking error details when the database is unavailable', function (): void {
    DB::shouldReceive('connection->select')->andThrow(new RuntimeException('SQLSTATE secret-host:3306 refused'));

    $response = $this->getJson('/api/v1/health/ready')
        ->assertStatus(503)
        ->assertExactJson(['status' => 'unavailable', 'checks' => ['database' => 'unavailable', 'cache' => 'ok', 'storage' => 'ok', 'queue' => 'ok']]);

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

it('hides the metrics endpoint when no token is configured', function (): void {
    config()->set('monitoring.metrics_token', '');

    $this->withHeaders(['Authorization' => 'Bearer anything'])
        ->getJson('/api/v1/health/metrics')
        ->assertNotFound();
});

it('rejects the metrics endpoint with a wrong token as if absent', function (): void {
    config()->set('monitoring.metrics_token', 'secret-metrics-token');

    $this->withHeaders(['Authorization' => 'Bearer wrong'])
        ->getJson('/api/v1/health/metrics')
        ->assertNotFound();
});

it('serves operational gauges with the right token', function (): void {
    config()->set('monitoring.metrics_token', 'secret-metrics-token');
    config()->set('features.whatsapp', true);
    config()->set('whatsapp.provider', 'simulated');

    $this->withHeaders(['Authorization' => 'Bearer secret-metrics-token'])
        ->getJson('/api/v1/health/metrics')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('features.whatsapp', true)
        ->assertJsonPath('providers.whatsapp', 'simulated')
        ->assertJsonPath('queue.connection', 'sync')
        ->assertJsonPath('queue.pending', 0)
        ->assertJsonPath('scheduler.stale', true)
        ->assertJsonPath('scheduler.last_run_at', null);
});

it('reports the scheduler as healthy when the heartbeat is fresh', function (): void {
    config()->set('monitoring.metrics_token', 'secret-metrics-token');
    cache()->put((string) config('monitoring.scheduler_heartbeat_key'), now()->getTimestamp(), now()->addHour());

    $this->withHeaders(['Authorization' => 'Bearer secret-metrics-token'])
        ->getJson('/api/v1/health/metrics')
        ->assertOk()
        ->assertJsonPath('scheduler.stale', false);
});
