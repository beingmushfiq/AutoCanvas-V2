<?php

declare(strict_types=1);

namespace App\Modules\Ai\Providers;

/**
 * Labelled raster stand-in for local development and tests (never enabled in production).
 * Produces a genuine PNG via GD so the media byte-inspection pipeline runs end to end.
 * `[ai:fail]` in the prompt simulates a provider outage; `[ai:auth]` simulates a rejected key.
 */
final class SimulatedImageProvider implements AiImageProvider
{
    public function key(): string
    {
        return 'simulated';
    }

    public function generate(ImageRequest $request, string $apiKey): ImageResult
    {
        if (str_contains($request->prompt, '[ai:auth]')) {
            throw new ProviderError(ProviderError::AUTH, 'The provider rejected the key.');
        }
        if (str_contains($request->prompt, '[ai:fail]')) {
            throw new ProviderError(ProviderError::UNAVAILABLE, 'The image provider is temporarily unavailable. Try again later.');
        }

        [$w, $h] = array_map('intval', explode('x', $request->size) + [512, 512]);
        $width = max(256, min(1536, $w > 0 ? $w : 512));
        $height = max(256, min(1536, $h > 0 ? $h : 512));
        // Scale down in-memory generation for speed while keeping exact aspect ratio.
        $scale = min(1.0, 512 / max($width, $height));
        $pw = max(64, (int) round($width * $scale));
        $ph = max(64, (int) round($height * $scale));

        $img = imagecreatetruecolor($pw, $ph);
        if ($img === false) {
            throw new ProviderError(ProviderError::UNAVAILABLE, 'Unable to allocate simulated image canvas.');
        }
        $bg = imagecolorallocate($img, 24, 34, 52);
        $accent = imagecolorallocate($img, 99, 102, 241);
        $fg = imagecolorallocate($img, 241, 245, 249);
        if ($bg !== false && $accent !== false && $fg !== false) {
            imagefilledrectangle($img, 0, 0, $pw, $ph, $bg);
            imagefilledrectangle($img, 0, 0, $pw, 12, $accent);
            imagestring($img, 5, 20, 32, 'SIMULATED AI IMAGE', $fg);
            imagestring($img, 3, 20, 62, 'Not a real AI model output', $fg);
            imagestring($img, 3, 20, 88, 'Size: '.$request->size, $fg);
            imagestring($img, 2, 20, 118, mb_substr(preg_replace('/\s+/', ' ', $request->prompt) ?? '', 0, 48), $fg);
        }

        ob_start();
        imagepng($img);
        $bytes = (string) ob_get_clean();
        unset($img);

        return new ImageResult($bytes, 'image/png', $request->model);
    }
}
