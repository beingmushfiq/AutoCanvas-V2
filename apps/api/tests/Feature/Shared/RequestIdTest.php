<?php

declare(strict_types=1);

it('generates a request ID when none is supplied', function (): void {
    $id = $this->getJson('/api/v1/health/live')->headers->get('X-Request-Id');

    expect($id)->toMatch('/^req_[0-9a-z]{26}$/');
});

it('echoes a safe client-supplied request ID', function (): void {
    $this->getJson('/api/v1/health/live', ['X-Request-Id' => 'lb-trace-1234567890'])
        ->assertHeader('X-Request-Id', 'lb-trace-1234567890');
});

it('replaces an unsafe client-supplied request ID', function (string $unsafe): void {
    $id = $this->getJson('/api/v1/health/live', ['X-Request-Id' => $unsafe])->headers->get('X-Request-Id');

    expect($id)->not->toBe($unsafe)->toStartWith('req_');
})->with([
    'too short' => 'abc',
    'log injection' => "abcdefgh\nFAKE LOG LINE",
    'html' => '<script>alert(1)</script>',
    'too long' => str_repeat('a', 129),
]);

it('uses the same request ID in the error body and header', function (): void {
    $response = $this->getJson('/api/v1/does-not-exist', ['X-Request-Id' => 'trace-abcdefgh']);

    $response->assertHeader('X-Request-Id', 'trace-abcdefgh')
        ->assertJsonPath('error.request_id', 'trace-abcdefgh');
});
