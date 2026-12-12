<?php

declare(strict_types=1);

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Audit\Domain\AuditEvent;

it('requires audit.view', function (): void {
    [, $workspace] = orgOwner();
    $editor = addMember($workspace, ['editor']);
    $admin = addMember($workspace, ['admin'], twoFactor: true);

    $this->actingAs($editor)->getJson("/api/v1/workspaces/{$workspace->id}/audit-events")
        ->assertForbidden()->assertJsonPath('error.details.permission', 'audit.view');
    $this->actingAs($admin)->getJson("/api/v1/workspaces/{$workspace->id}/audit-events")
        ->assertOk()->assertJsonStructure(['data', 'meta' => ['next_cursor', 'prev_cursor', 'per_page']]);
});

it('is append-only', function (): void {
    $event = app(AuditLog::class)->record('test.event');

    expect(fn () => $event->update(['action' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $event->delete())->toThrow(LogicException::class);
});

it('redacts secret-looking metadata', function (): void {
    $event = app(AuditLog::class)->record('test.event', metadata: [
        'email' => 'a@example.com',
        'password' => 'hunter2',
        'nested' => ['api_token' => 'abc', 'role' => 'editor'],
    ]);

    // toEqual, not toBe: MySQL JSON columns do not preserve key order.
    expect(AuditEvent::query()->findOrFail($event->id)->metadata)->toEqual([
        'email' => 'a@example.com',
        'password' => '[redacted]',
        'nested' => ['api_token' => '[redacted]', 'role' => 'editor'],
    ]);
});
