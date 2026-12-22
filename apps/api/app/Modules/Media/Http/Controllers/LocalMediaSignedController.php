<?php

declare(strict_types=1);

namespace App\Modules\Media\Http\Controllers;

use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves temporary-signed upload and download URLs for the local private media disk.
 * Never accessible without a valid HMAC signature and rejects path traversal.
 */
final class LocalMediaSignedController
{
    public function preflight(): Response
    {
        return response('', 204, $this->corsHeaders());
    }

    public function upload(Request $request): JsonResponse
    {
        $key = $this->validatedKey($request);
        $diskName = (string) config('media.disk', 'local');
        $disk = Storage::disk($diskName);

        $body = $request->getContent();
        $maxBytes = (int) config('media.origins.ugc.max_bytes', 500 * 1024 * 1024);
        if (strlen($body) > $maxBytes) {
            throw new ApiException('media.too_large', 'Upload body exceeds maximum allowed size.', 413);
        }

        $disk->put($key, $body, ['visibility' => 'private']);

        return new JsonResponse(['status' => 'stored', 'bytes' => strlen($body)], 200, $this->corsHeaders());
    }

    public function download(Request $request): StreamedResponse
    {
        $key = $this->validatedKey($request);
        $diskName = (string) config('media.disk', 'local');
        $disk = Storage::disk($diskName);

        if (! $disk->exists($key)) {
            throw new ApiException('not_found', 'Media file not found.', 404);
        }

        $mime = $disk->mimeType($key) ?: 'application/octet-stream';

        return response()->stream(static function () use ($disk, $key): void {
            $stream = $disk->readStream($key);
            if (is_resource($stream)) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            ...$this->corsHeaders(),
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    private function validatedKey(Request $request): string
    {
        if (! $request->hasValidSignature()) {
            throw new ApiException('media.invalid_signature', 'Signed media URL is invalid or expired.', 403);
        }

        $key = (string) $request->query('key', '');
        if ($key === '' || str_contains($key, '..') || str_contains($key, "\0") || str_starts_with($key, '/') || str_contains($key, '\\')) {
            throw new ApiException('media.invalid_key', 'Invalid media storage key.', 422);
        }

        if (! preg_match('/^[a-zA-Z0-9._\-\/]+$/', $key)) {
            throw new ApiException('media.invalid_key', 'Invalid media storage key.', 422);
        }

        return $key;
    }

    /** @return array<string, string> */
    private function corsHeaders(): array
    {
        $origin = rtrim((string) config('app.web_url', 'http://localhost:5173'), '/');

        return [
            'Access-Control-Allow-Origin' => $origin,
            'Access-Control-Allow-Methods' => 'PUT, GET, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, X-Requested-With',
            'Access-Control-Max-Age' => '600',
        ];
    }
}
