<?php

declare(strict_types=1);

namespace App\Modules\Crm\Application;

use App\Modules\Crm\Contracts\CrmSignal;
use App\Modules\Crm\Contracts\CrmSyncPort;
use App\Modules\Crm\Domain\CrmContact;
use App\Modules\Crm\Domain\CrmTimelineEvent;
use Illuminate\Support\Facades\DB;

/** Default local implementation of CrmSyncPort storing directly in AutoCanvas CRM tables. */
final class LocalCrmAdapter implements CrmSyncPort
{
    public function __construct(private readonly IdentityResolver $resolver) {}

    public function upsertFromSignal(CrmSignal $signal): CrmContact
    {
        $email = IdentityResolver::normalizeEmail($signal->email);
        $phone = IdentityResolver::normalizePhone($signal->phone);

        return DB::transaction(function () use ($signal, $email, $phone): CrmContact {
            $contact = $this->resolver->resolveExact($signal->workspaceId, $email, $phone, $signal->channel, $signal->externalId);

            if ($contact === null) {
                $contact = CrmContact::query()->create([
                    'workspace_id' => $signal->workspaceId,
                    'brand_id' => $signal->brandId,
                    'full_name' => mb_substr(trim($signal->fullName) ?: 'Unknown Contact', 0, 160),
                    'email_normalized' => $email,
                    'phone_e164' => $phone,
                    'lifecycle' => 'lead',
                    'source' => $signal->source ?? $signal->channel,
                    'source_ref' => mb_substr($signal->externalId, 0, 160),
                    'attribution' => $signal->attribution,
                ]);
            } elseif ($contact->attribution === null && $signal->attribution !== null) {
                $contact->forceFill(['attribution' => $signal->attribution])->save();
            }

            $this->resolver->linkIdentity($contact, $signal->channel, $signal->externalId, $signal->fullName);

            CrmTimelineEvent::query()->create([
                'workspace_id' => $signal->workspaceId,
                'contact_id' => $contact->id,
                'type' => in_array($signal->channel, ['whatsapp', 'ad_lead'], true) ? ($signal->channel === 'whatsapp' ? 'whatsapp_message' : 'ad_lead') : 'form_submitted',
                'source' => $signal->source ?? $signal->channel,
                'summary' => mb_substr($signal->summary ?? "Signal received via {$signal->channel}.", 0, 1000),
                'occurred_at' => now(),
            ]);

            return LeadScorer::recompute($contact);
        });
    }
}
