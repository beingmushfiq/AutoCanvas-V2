<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** OpenAI Chat Completions over HTTPS. */
final class OpenAiProvider implements AiTextProvider
{
    private const BASE = 'https://api.openai.com/v1';

    public function key(): string
    {
        return 'openai';
    }

    public function generate(TextRequest $request, string $apiKey): TextResult
    {
        $response = $this->send(fn () => $this->http($apiKey)->post(self::BASE.'/chat/completions', [
            'model' => $request->model,
            'max_completion_tokens' => $request->maxOutputTokens,
            'messages' => [['role' => 'system', 'content' => $request->system], ['role' => 'user', 'content' => $request->user]],
        ]));
        $choice = $response->json('choices.0');

        return new TextResult(
            (string) ($choice['message']['content'] ?? ''),
            (int) $response->json('usage.prompt_tokens', 0),
            (int) $response->json('usage.completion_tokens', 0),
            (string) $response->json('model', $request->model),
            ($choice['finish_reason'] ?? null) === 'length',
        );
    }

    public function testKey(string $apiKey): void
    {
        $this->send(fn () => $this->http($apiKey)->get(self::BASE.'/models'));
    }

    private function http(string $apiKey): PendingRequest
    {
        return Http::withToken($apiKey)->acceptJson()->timeout((int) config('ai.request_timeout_seconds'))->connectTimeout(10);
    }

    /** @param callable(): Response $call */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new ProviderError(ProviderError::UNAVAILABLE, 'OpenAI couldn\'t be reached. Try again later.');
        }

        return match (true) {
            in_array($response->status(), [401, 403], true) => throw new ProviderError(ProviderError::AUTH, 'OpenAI rejected the API key.'),
            $response->status() === 429 => throw new ProviderError(ProviderError::RATE_LIMITED, 'OpenAI is rate limiting requests or the account has no quota.'),
            $response->failed() => throw new ProviderError(ProviderError::UNAVAILABLE, 'OpenAI returned an error ('.$response->status().').'),
            default => $response,
        };
    }
}
