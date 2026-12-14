<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Google Gemini generateContent over HTTPS. The key goes in a header, never the URL. */
final class GeminiProvider implements AiTextProvider
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta';

    public function key(): string
    {
        return 'gemini';
    }

    public function generate(TextRequest $request, string $apiKey): TextResult
    {
        $response = $this->send(fn () => $this->http($apiKey)->post(self::BASE.'/models/'.rawurlencode($request->model).':generateContent', [
            'systemInstruction' => ['parts' => [['text' => $request->system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $request->user]]]],
            'generationConfig' => ['maxOutputTokens' => $request->maxOutputTokens],
        ]));
        $candidate = $response->json('candidates.0');
        if (($candidate['finishReason'] ?? null) === 'SAFETY' || $candidate === null) {
            throw new ProviderError(ProviderError::REFUSED, 'The model declined this request. Try rephrasing the instructions.');
        }
        $text = implode('', array_map(fn ($p) => (string) ($p['text'] ?? ''), $candidate['content']['parts'] ?? []));

        return new TextResult(
            $text,
            (int) $response->json('usageMetadata.promptTokenCount', 0),
            (int) $response->json('usageMetadata.candidatesTokenCount', 0) + (int) $response->json('usageMetadata.thoughtsTokenCount', 0),
            $request->model,
            ($candidate['finishReason'] ?? null) === 'MAX_TOKENS',
        );
    }

    public function testKey(string $apiKey): void
    {
        $this->send(fn () => $this->http($apiKey)->get(self::BASE.'/models'));
    }

    private function http(string $apiKey): PendingRequest
    {
        return Http::withHeaders(['x-goog-api-key' => $apiKey])->acceptJson()->timeout((int) config('ai.request_timeout_seconds'))->connectTimeout(10);
    }

    /** @param callable(): Response $call */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new ProviderError(ProviderError::UNAVAILABLE, 'Gemini couldn\'t be reached. Try again later.');
        }

        return match (true) {
            in_array($response->status(), [401, 403], true) || ($response->status() === 400 && str_contains((string) $response->json('error.message'), 'API key')) => throw new ProviderError(ProviderError::AUTH, 'Google rejected the API key.'),
            $response->status() === 429 => throw new ProviderError(ProviderError::RATE_LIMITED, 'Gemini is rate limiting requests or the project has no quota.'),
            $response->failed() => throw new ProviderError(ProviderError::UNAVAILABLE, 'Gemini returned an error ('.$response->status().').'),
            default => $response,
        };
    }
}
