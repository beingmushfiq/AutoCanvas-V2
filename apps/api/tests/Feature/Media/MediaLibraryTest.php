<?php

declare(strict_types=1);

use App\Modules\Media\Domain\MediaAsset;

beforeEach(function (): void {
    [$this->owner, $this->ws] = orgOwner();
    $this->actingAs($this->owner);
    $this->base = "/api/v1/workspaces/{$this->ws->id}/media";
});

/** Starts an upload, "uploads" the bytes and completes it; returns the processed asset JSON. */
function uploadMedia($test, string $bytes, string $type = 'image/png', string $filename = 'photo.png', array $extra = []): array
{
    $start = $test->postJson("{$test->base}/uploads", ['filename' => $filename, 'content_type' => $type, 'size_bytes' => strlen($bytes), ...$extra])
        ->assertCreated();
    $id = $start->json('data.id');
    $test->storage->uploadAs(MediaAsset::query()->findOrFail($id)->storage_key, $bytes);
    $test->postJson("{$test->base}/{$id}/complete")->assertStatus(202);

    return $test->getJson("{$test->base}/{$id}")->assertOk()->json('data');
}

it('signs a direct upload to an opaque, tenant-prefixed key', function (): void {
    $response = $this->postJson("{$this->base}/uploads", ['filename' => '../../etc/<script>evil.png', 'content_type' => 'image/png', 'size_bytes' => 1234])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('upload.method', 'PUT')
        ->assertJsonPath('upload.headers.Content-Type', 'image/png');

    $asset = MediaAsset::query()->findOrFail($response->json('data.id'));
    expect($asset->storage_key)->toBe("workspaces/{$this->ws->id}/media/{$asset->id}/original")
        ->and($asset->filename)->toBe('scriptevil.png')
        ->and($response->json('upload.url'))->toContain($asset->storage_key);
});

it('rejects disallowed types, oversized files and full quotas before signing', function (): void {
    $this->postJson("{$this->base}/uploads", ['filename' => 'a.svg', 'content_type' => 'image/svg+xml', 'size_bytes' => 10])
        ->assertStatus(422)->assertJsonStructure(['error' => ['details' => ['fields' => ['content_type']]]]);
    $this->postJson("{$this->base}/uploads", ['filename' => 'a.png', 'content_type' => 'image/png', 'size_bytes' => 21 * 1024 * 1024])
        ->assertStatus(422)->assertJsonPath('error.code', 'media.too_large');

    config(['media.workspace_quota_bytes' => 1000]);
    $this->postJson("{$this->base}/uploads", ['filename' => 'a.png', 'content_type' => 'image/png', 'size_bytes' => 1001])
        ->assertStatus(422)->assertJsonPath('error.code', 'media.quota_exceeded');
});

it('inspects the real file, records metadata and makes a thumbnail', function (): void {
    $asset = uploadMedia($this, pngBytes(1200, 800));

    expect($asset['status'])->toBe('ready')
        ->and($asset['mime_type'])->toBe('image/png')
        ->and([$asset['width'], $asset['height']])->toBe([1200, 800])
        ->and($asset['urls']['original'])->toContain('signature=')
        ->and($asset['urls']['thumbnail'])->toContain('thumbnail.webp');

    $thumbKey = "workspaces/{$this->ws->id}/media/{$asset['id']}/thumbnail.webp";
    [$w, $h] = getimagesizefromstring($this->storage->objects[$thumbKey]['bytes']) ?: [0, 0];
    expect([$w, $h])->toBe([480, 320]);
});

it('rejects files whose content is not an allowed image, whatever they claim to be', function (string $bytes, string $reason): void {
    $asset = uploadMedia($this, $bytes);

    expect($asset['status'])->toBe('rejected')->and($asset['failure_reason'])->toBe($reason)
        ->and($asset['urls']['original'])->toBeNull();
})->with([
    'html posing as png' => ['<html><script>alert(1)</script></html>', 'file_type_not_allowed'],
    'php posing as png' => ["<?php system(\$_GET['c']); ?>", 'file_type_not_allowed'],
    'truncated png' => [substr(pngBytes(), 0, 30), 'unreadable_image'],
]);

it('rejects a completion whose file never arrived, and cannot complete twice', function (): void {
    $id = $this->postJson("{$this->base}/uploads", ['filename' => 'a.png', 'content_type' => 'image/png', 'size_bytes' => 10])->json('data.id');

    $this->postJson("{$this->base}/{$id}/complete")->assertStatus(202);
    $this->getJson("{$this->base}/{$id}")->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.failure_reason', 'upload_missing');
    $this->postJson("{$this->base}/{$id}/complete")->assertStatus(409)->assertJsonPath('error.code', 'media.not_pending');
});

it('guards against decompression bombs', function (): void {
    config(['media.max_pixels' => 1000]);

    expect(uploadMedia($this, pngBytes(100, 100))['failure_reason'])->toBe('image_too_large');
});

it('updates metadata but only links brands of the same workspace', function (): void {
    $asset = uploadMedia($this, pngBytes());
    $brand = createBrand($this, $this->ws);
    [, $otherWs] = orgOwner(name: 'Other');
    $this->actingAs($otherWs->memberships()->firstOrFail()->user);
    $foreignBrand = createBrand($this, $otherWs, 'Foreign');
    $this->actingAs($this->owner);

    $this->patchJson("{$this->base}/{$asset['id']}", ['alt_text' => 'Blue square', 'rights_status' => 'licensed', 'brand_id' => $brand['id']])
        ->assertOk()->assertJsonPath('data.alt_text', 'Blue square')->assertJsonPath('data.brand_id', $brand['id']);
    $this->patchJson("{$this->base}/{$asset['id']}", ['brand_id' => $foreignBrand['id']])
        ->assertStatus(422)->assertJsonPath('error.code', 'media.unknown_brand');
});

it('lists media with usage, newest first, filterable by brand', function (): void {
    $brand = createBrand($this, $this->ws);
    uploadMedia($this, pngBytes());
    uploadMedia($this, pngBytes(), extra: ['brand_id' => $brand['id']]);

    $this->getJson($this->base)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.quota_bytes', 5 * 1024 * 1024 * 1024);
    $this->getJson("{$this->base}?brand_id={$brand['id']}")->assertJsonCount(1, 'data');
});

it('deletes from the library at once and removes stored files', function (): void {
    $asset = uploadMedia($this, pngBytes());
    $brand = createBrand($this, $this->ws);
    $this->patchJson("/api/v1/workspaces/{$this->ws->id}/brands/{$brand['id']}", ['logo_asset_id' => $asset['id']])->assertOk();

    $this->deleteJson("{$this->base}/{$asset['id']}")->assertNoContent();

    $this->getJson("{$this->base}/{$asset['id']}")->assertNotFound();
    expect($this->storage->objects)->toBe([])
        ->and($this->getJson("/api/v1/workspaces/{$this->ws->id}/brands/{$brand['id']}")->json('data.logo'))->toBeNull();
});

it('enforces media permissions', function (): void {
    $asset = uploadMedia($this, pngBytes());
    $viewer = addMember($this->ws, ['viewer']);
    $contributor = addMember($this->ws, ['contributor']);

    $this->actingAs($viewer)->getJson("{$this->base}/{$asset['id']}")->assertOk();
    $this->actingAs($viewer)->postJson("{$this->base}/uploads", ['filename' => 'a.png', 'content_type' => 'image/png', 'size_bytes' => 10])
        ->assertForbidden()->assertJsonPath('error.details.permission', 'content.create');
    $this->actingAs($contributor)->deleteJson("{$this->base}/{$asset['id']}")
        ->assertForbidden()->assertJsonPath('error.details.permission', 'content.delete');
});
