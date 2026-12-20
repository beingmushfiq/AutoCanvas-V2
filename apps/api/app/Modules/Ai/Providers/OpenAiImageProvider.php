<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

use Illuminate\Support\Facades\Http;

/** OpenAI Images API adapter over HTTPS. Never returns inline SVG or unverified URLs. */
final class OpenAiImageProvider implements AiImageProvider
{
    public function key(): string
    {
        return 'openai';
    }

    public function generate(ImageRequest $request, string $apiKey): ImageResult
    {
        $response = Http::withToken($apiKey)
            ->timeout((int) config('ai.request_timeout_seconds', 90))
            ->acceptJson()
            ->post('https://api.openai.com/v1/images/generations', [
                'model' => $request->model,
                'prompt' => $request->prompt,
                'size' => $request->size,
                'n' => 1,
                'response_format' => 'b64_json',
            ]);

        if ($response->status() === 401 || $response->status() === 403) {
            throw new ProviderError(ProviderError::AUTH, 'OpenAI rejected the API key.');
        }
        if ($response->status() === 429) {
            throw new ProviderError(ProviderError::UNAVAILABLE, 'OpenAI rate limit reached. Try again later.');
        }
        if ($response->failed()) {
            $message = (string) ($response->json('error.message') ?? 'OpenAI image generation failed.');
            throw new ProviderError(ProviderError::UNAVAILABLE, mb_substr($message, 0, 300));
        }

        $b64 = $response->json('data.0.b64_json');
        if (! is_string($b64) || $b64 === '') {
            throw new ProviderError(ProviderError::UNAVAILABLE, 'OpenAI returned no image data.');
        }
        $bytes = base64_decode($b64, true);
        if ($bytes === false || $bytes === '') {
            throw new ProviderError(ProviderError::UNAVAILABLE, 'OpenAI returned invalid base64 image data.');
        }

        return new ImageResult($bytes, 'image/png', $request->model);
    }
}
