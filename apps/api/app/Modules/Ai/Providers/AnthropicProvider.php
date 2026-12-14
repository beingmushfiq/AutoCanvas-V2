<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use GuzzleHttp\Client as GuzzleClient;

/** Claude through the official Anthropic PHP SDK. */
final class AnthropicProvider implements AiTextProvider
{
    public function key(): string
    {
        return 'anthropic';
    }

    public function generate(TextRequest $request, string $apiKey): TextResult
    {
        try {
            $message = $this->client($apiKey)->beta->messages->create(
                maxTokens: $request->maxOutputTokens,
                messages: [['role' => 'user', 'content' => $request->user]],
                model: $request->model,
                system: $request->system,
                // Short marketing copy: low effort keeps cost and latency down.
                outputConfig: ['effort' => 'low'],
                // If the model declines for policy reasons, let Anthropic retry on its default fallback.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new ProviderError(ProviderError::AUTH, 'Anthropic rejected the API key.');
        } catch (RateLimitException) {
            throw new ProviderError(ProviderError::RATE_LIMITED, 'Anthropic is rate limiting requests. Try again shortly.');
        } catch (APIStatusException|APIConnectionException) {
            throw new ProviderError(ProviderError::UNAVAILABLE, 'Anthropic is unavailable right now. Try again later.');
        }

        if ($message->stopReason === 'refusal') {
            throw new ProviderError(ProviderError::REFUSED, 'The model declined this request. Try rephrasing the instructions.');
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block instanceof BetaTextBlock) {
                $text .= $block->text;
            }
        }

        return new TextResult(
            $text,
            $message->usage->inputTokens + (int) $message->usage->cacheReadInputTokens + (int) $message->usage->cacheCreationInputTokens,
            $message->usage->outputTokens,
            $message->model,
            $message->stopReason === 'max_tokens',
        );
    }

    public function testKey(string $apiKey): void
    {
        try {
            $this->client($apiKey)->models->list();
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new ProviderError(ProviderError::AUTH, 'Anthropic rejected the API key.');
        } catch (APIStatusException|APIConnectionException) {
            throw new ProviderError(ProviderError::UNAVAILABLE, 'Anthropic couldn\'t be reached to check the key.');
        }
    }

    private function client(string $apiKey): Client
    {
        return new Client(apiKey: $apiKey, requestOptions: [
            'transporter' => new GuzzleClient(['timeout' => (float) config('ai.request_timeout_seconds')]),
            'maxRetries' => 1,
        ]);
    }
}
