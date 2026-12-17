<?php

declare(strict_types=1);

use App\Shared\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

it('adds baseline security headers to API JSON responses', function (): void {
    $this->getJson('/api/v1/health/live')
        ->assertOk()
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'")
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
});

it('does not advertise HSTS over plaintext HTTP', function (): void {
    $response = $this->getJson('/api/v1/health/live')->assertOk();

    expect($response->headers->has('Strict-Transport-Security'))->toBeFalse();
});

it('keeps a response\'s own Content-Security-Policy instead of clamping it', function (): void {
    $middleware = new SecurityHeaders;
    $scoped = "default-src 'none'; style-src 'self'; img-src 'self' data:";

    $response = $middleware->handle(Request::create('/api/v1/hosted/demo'), function () use ($scoped): Response {
        return new Response('<!doctype html>', 200, ['Content-Security-Policy' => $scoped]);
    });

    expect($response->headers->get('Content-Security-Policy'))->toBe($scoped)
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('advertises HSTS over HTTPS', function (): void {
    $middleware = new SecurityHeaders;

    $response = $middleware->handle(Request::create('https://app.example.com/api/v1/health/live'), function (): Response {
        return new Response('{}', 200, ['Content-Type' => 'application/json']);
    });

    expect($response->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000; includeSubDomains');
});
