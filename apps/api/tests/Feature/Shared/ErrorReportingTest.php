<?php

declare(strict_types=1);

use App\Shared\Http\Middleware\AssignRequestId;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Sentry\Event;
use Sentry\SentrySdk;
use Sentry\State\Scope;

it('keeps the error reporter dormant until a DSN is configured', function (): void {
    // No SENTRY_LARAVEL_DSN in the test environment, so nothing is ever transmitted.
    expect(config('sentry.dsn'))->toBeNull();

    $client = SentrySdk::getCurrentHub()->getClient();
    expect($client)->not->toBeNull();
    expect($client->getOptions()->getDsn())->toBeNull();
});

it('never attaches personal data or performance traffic by default', function (): void {
    $options = SentrySdk::getCurrentHub()->getClient()->getOptions();

    expect($options->shouldSendDefaultPii())->toBeFalse();
    expect($options->getTracesSampleRate())->toBeNull();
});

it('tags the Sentry scope with the request id for log correlation', function (): void {
    $middleware = new AssignRequestId;
    $request = Request::create('/api/v1/health/live', 'GET');

    $response = $middleware->handle($request, fn (): Response => new Response('', 200));
    $requestId = $response->headers->get(AssignRequestId::HEADER);

    expect($requestId)->toStartWith('req_');

    // Reading the tag back: apply the live scope to a throwaway event and inspect it.
    $event = Event::createEvent();
    SentrySdk::getCurrentHub()->configureScope(function (Scope $scope) use ($event): void {
        $scope->applyToEvent($event);
    });

    expect($event->getTags())->toHaveKey('request_id', $requestId);
});
