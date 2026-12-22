<?php

declare(strict_types=1);

use App\Modules\Media\Application\LocalSignedMediaStorage;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
    config(['media.disk' => 'local', 'app.web_url' => 'http://localhost:5173']);
});

it('signs, uploads, reads, downloads, deletes, and pings using the local private disk', function (): void {
    $storage = new LocalSignedMediaStorage('local');
    $key = 'workspaces/01900000-0000-7000-8000-000000000001/media/test-image.png';
    $payload = "\x89PNG\r\n\x1a\nfake-bytes";

    expect($storage->ping())->toBeTrue();

    $upload = $storage->presignUpload($key, 'image/png', now()->addMinutes(10));
    expect($upload['url'])->toContain('/api/v1/media/signed/upload')
        ->and($upload['url'])->toContain('signature=');

    $this->call('PUT', $upload['url'], [], [], [], ['CONTENT_TYPE' => 'image/png'], $payload)
        ->assertOk()
        ->assertJsonPath('status', 'stored');

    expect($storage->size($key))->toBe(strlen($payload))
        ->and($storage->readHead($key, 8))->toBe(substr($payload, 0, 8))
        ->and($storage->read($key))->toBe($payload);

    $downloadUrl = $storage->temporaryUrl($key, now()->addMinutes(10));
    $this->get($downloadUrl)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $storage->delete([$key]);
    expect($storage->size($key))->toBeNull();
});

it('rejects unsigned, tampered, or expired signed media URLs and path traversal', function (): void {
    $this->call('PUT', '/api/v1/media/signed/upload?key=abc.png', [], [], [], [], 'evil')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'media.invalid_signature');

    $storage = new LocalSignedMediaStorage('local');
    $expired = $storage->presignUpload('workspaces/x/a.png', 'image/png', now()->subMinute());
    $this->call('PUT', $expired['url'], [], [], [], [], 'late')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'media.invalid_signature');

    $traversal = $storage->presignUpload('../secret.env', 'text/plain', now()->addMinutes(5));
    $this->call('PUT', $traversal['url'], [], [], [], [], 'bad')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'media.invalid_key');
});
