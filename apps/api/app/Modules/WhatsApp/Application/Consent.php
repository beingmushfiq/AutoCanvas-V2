<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\WhatsApp\Domain\WaConsent;
use App\Modules\WhatsApp\Domain\WaContact;
use App\Modules\WhatsApp\Domain\WaSuppression;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Consent per contact and purpose as append-only evidence, and suppressions that stop every
 * outbound message at once (WHATSAPP_AUTOMATION.md §3). Consent is never inferred from a number or
 * an existing relationship.
 */
final class Consent
{
    public function __construct(private readonly AuditLog $audit) {}

    /** @return array<string, WaConsent> latest record per purpose */
    public function current(WaContact $contact): array
    {
        $latest = [];
        foreach (WaConsent::query()->where('contact_id', $contact->id)->orderBy('occurred_at')->orderBy('created_at')->get() as $record) {
            $latest[$record->purpose] = $record;
        }

        return $latest;
    }

    public function has(WaContact $contact, string $purpose): bool
    {
        return ($this->current($contact)[$purpose] ?? null)?->status === 'granted';
    }

    public function isSuppressed(string $workspaceId, string $waId): bool
    {
        return WaSuppression::query()->where('workspace_id', $workspaceId)->where('wa_id', $waId)->exists();
    }

    /**
     * @param  array{purpose: string, status: string, method: string, source?: string|null, notice_version?: string|null, language?: string|null, evidence?: string|null}  $data
     */
    public function record(Workspace $workspace, WaContact $contact, array $data, ?string $userId): WaConsent
    {
        $errors = [];
        if (! array_key_exists($data['purpose'], (array) config('whatsapp.consent_purposes'))) {
            $errors['purpose'][] = 'Choose a purpose from the list.';
        }
        if (! array_key_exists($data['method'], (array) config('whatsapp.consent_methods'))) {
            $errors['method'][] = 'Choose how consent was collected.';
        }
        if ($data['status'] === 'granted' && $data['method'] !== 'inbound_keyword' && trim((string) ($data['evidence'] ?? '')) === '') {
            $errors['evidence'][] = 'Say where the proof of consent is kept (form id, signed paper, recording).';
        }
        if ($errors !== []) {
            throw new ApiException('validation_failed', 'The consent record has problems to fix.', 422, ['fields' => $errors]);
        }

        return DB::transaction(function () use ($workspace, $contact, $data, $userId): WaConsent {
            $record = WaConsent::query()->create([
                'workspace_id' => $workspace->id, 'contact_id' => $contact->id, 'purpose' => $data['purpose'], 'status' => $data['status'],
                'method' => $data['method'], 'source' => $data['source'] ?? null, 'notice_version' => $data['notice_version'] ?? null,
                'language' => $data['language'] ?? null, 'evidence' => $data['evidence'] ?? null, 'recorded_by' => $userId,
                'occurred_at' => now(), 'created_at' => now(),
            ]);
            $this->audit->record($data['status'] === 'granted' ? 'whatsapp.consent_granted' : 'whatsapp.consent_withdrawn', $workspace, $contact, ['purpose' => $data['purpose'], 'method' => $data['method']]);

            return $record;
        });
    }

    /** Opt-out: withdraws every purpose and suppresses the number, immediately. */
    public function optOut(Workspace $workspace, WaContact $contact, string $method, string $evidence, ?string $userId = null): void
    {
        DB::transaction(function () use ($workspace, $contact, $method, $evidence, $userId): void {
            foreach (array_keys((array) config('whatsapp.consent_purposes')) as $purpose) {
                WaConsent::query()->create([
                    'workspace_id' => $workspace->id, 'contact_id' => $contact->id, 'purpose' => (string) $purpose, 'status' => 'withdrawn',
                    'method' => $method, 'evidence' => $evidence, 'recorded_by' => $userId, 'occurred_at' => now(), 'created_at' => now(),
                ]);
            }
            WaSuppression::query()->updateOrCreate(['workspace_id' => $workspace->id, 'wa_id' => $contact->wa_id], ['reason' => 'opt_out', 'note' => $evidence, 'created_by' => $userId]);
        });
        $this->audit->record('whatsapp.contact_suppressed', $workspace, $contact, ['reason' => 'opt_out', 'method' => $method]);
    }

    public function suppress(Workspace $workspace, WaContact $contact, string $note, string $userId): void
    {
        WaSuppression::query()->updateOrCreate(['workspace_id' => $workspace->id, 'wa_id' => $contact->wa_id], ['reason' => 'manual', 'note' => $note, 'created_by' => $userId]);
        $this->audit->record('whatsapp.contact_suppressed', $workspace, $contact, ['reason' => 'manual']);
    }

    /** Lifting a suppression needs the person to have asked (a keyword) or a new consent record. */
    public function unsuppress(Workspace $workspace, WaContact $contact): void
    {
        WaSuppression::query()->where('workspace_id', $workspace->id)->where('wa_id', $contact->wa_id)->delete();
        $this->audit->record('whatsapp.contact_unsuppressed', $workspace, $contact);
    }
}
