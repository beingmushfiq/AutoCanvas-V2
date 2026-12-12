<?php

declare(strict_types=1);

namespace App\Shared\Http\Errors;

use App\Shared\Http\Middleware\AssignRequestId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Renders every API failure in the standard envelope from docs/API_CONTRACT.md:
 * {"error": {"code", "message", "details"?, "request_id"}}.
 *
 * Unexpected exceptions get a generic message; stack traces, SQL and provider details stay in
 * the logs, findable by request_id.
 */
final class ApiErrorRenderer
{
    public function render(Throwable $e, Request $request): JsonResponse
    {
        [$status, $code, $message, $details, $headers] = $this->describe($e);

        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }
        $error['request_id'] = AssignRequestId::for($request);

        $headers[AssignRequestId::HEADER] = $error['request_id'];

        return new JsonResponse(['error' => $error], $status, $headers);
    }

    /**
     * @return array{int, string, string, array<string, mixed>, array<string, string>}
     */
    private function describe(Throwable $e): array
    {
        return match (true) {
            $e instanceof ApiException => [$e->status, $e->errorCode, $e->getMessage(), $e->details, $e->headers],
            $e instanceof ValidationException => [
                422, 'validation_failed', 'The request contains invalid fields.', ['fields' => $e->errors()], [],
            ],
            $e instanceof AuthenticationException => [401, 'unauthenticated', 'Sign in to continue.', [], []],
            $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => [
                403, 'forbidden', 'You do not have permission to perform this action.', [], [],
            ],
            // Cross-tenant records are also reported as not found (never 403) to avoid leaking existence.
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => [
                404, 'not_found', 'The requested resource was not found.', [], [],
            ],
            // CSRF token missing or stale, usually because the session expired.
            $e instanceof TokenMismatchException, $e instanceof HttpExceptionInterface && $e->getStatusCode() === 419 => [
                419, 'auth.session_expired', 'Your session expired. Refresh the page and try again.', [], [],
            ],
            $e instanceof MethodNotAllowedHttpException => [
                405, 'method_not_allowed', 'This method is not supported for this endpoint.', [], $this->headersOf($e),
            ],
            $e instanceof ThrottleRequestsException => [
                429, 'rate_limited', 'Too many requests. Try again later.', [], $this->headersOf($e),
            ],
            $e instanceof HttpExceptionInterface && $e->getStatusCode() === 503 => [
                503, 'service_unavailable', 'The service is temporarily unavailable.', [], $this->headersOf($e),
            ],
            $e instanceof HttpExceptionInterface && $e->getStatusCode() < 500 => [
                $e->getStatusCode(), 'http_error', 'The request could not be processed.', [], $this->headersOf($e),
            ],
            default => [500, 'server_error', 'Something went wrong on our side. Try again later.', [], []],
        };
    }

    /**
     * @return array<string, string>
     */
    private function headersOf(HttpExceptionInterface $e): array
    {
        $headers = [];
        foreach ($e->getHeaders() as $name => $value) {
            $headers[(string) $name] = is_array($value) ? implode(', ', array_map('strval', $value)) : (string) $value;
        }

        return $headers;
    }
}
