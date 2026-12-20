<?php

declare(strict_types=1);

namespace App\Modules\Crm\Application;

use App\Modules\Crm\Domain\CrmContact;
use App\Modules\Crm\Domain\CrmContactIdentity;
use App\Shared\Http\Errors\ApiException;

/**
 * Deterministic contact identity resolution within one workspace:
 * - Normalizes email (lowercase trimmed) and phone (E.164-like digits with leading +).
 * - Links new channel identities to an exact match.
 * - Never destructively auto-merges: when email matches Contact A and phone matches Contact B,
 *   raises 409 crm.identity_conflict so a human resolves it via manual merge.
 */
final class IdentityResolver
{
    public static function normalizeEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }
        $clean = strtolower(trim($email));

        return $clean !== '' && filter_var($clean, FILTER_VALIDATE_EMAIL) !== false ? $clean : null;
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $digits = preg_replace('/[^\d+]/', '', trim($phone));
        if ($digits === null || $digits === '') {
            return null;
        }
        $onlyDigits = preg_replace('/\D/', '', $digits) ?? '';
        if (strlen($onlyDigits) < 7 || strlen($onlyDigits) > 15) {
            return null;
        }

        return '+'.$onlyDigits;
    }

    public function resolveExact(string $workspaceId, ?string $emailNorm, ?string $phoneE164, ?string $channel = null, ?string $externalId = null): ?CrmContact
    {
        if ($channel !== null && $externalId !== null) {
            $identity = CrmContactIdentity::query()
                ->where('workspace_id', $workspaceId)
                ->where('channel', $channel)
                ->where('external_id', $externalId)
                ->first();
            if ($identity !== null) {
                return CrmContact::query()->where('workspace_id', $workspaceId)->whereNull('merged_into_id')->whereKey($identity->contact_id)->first();
            }
        }

        $byEmail = $emailNorm !== null
            ? CrmContact::query()->where('workspace_id', $workspaceId)->whereNull('merged_into_id')->where('email_normalized', $emailNorm)->first()
            : null;

        $byPhone = $phoneE164 !== null
            ? CrmContact::query()->where('workspace_id', $workspaceId)->whereNull('merged_into_id')->where('phone_e164', $phoneE164)->first()
            : null;

        if ($byEmail !== null && $byPhone !== null && $byEmail->id !== $byPhone->id) {
            throw new ApiException(
                'crm.identity_conflict',
                'Email and phone match two different contacts. Use manual merge to combine them safely.',
                409,
                ['email_contact_id' => $byEmail->id, 'phone_contact_id' => $byPhone->id],
            );
        }

        return $byEmail ?? $byPhone;
    }

    public function linkIdentity(CrmContact $contact, string $channel, string $externalId, ?string $label = null): void
    {
        CrmContactIdentity::query()->firstOrCreate(
            ['workspace_id' => $contact->workspace_id, 'channel' => $channel, 'external_id' => mb_substr($externalId, 0, 191)],
            ['contact_id' => $contact->id, 'label' => $label !== null ? mb_substr($label, 0, 160) : null],
        );
    }
}
