<?php

declare(strict_types=1);

namespace App\Modules\Crm\Contracts;

use App\Modules\Crm\Domain\CrmContact;

/**
 * Extension port decoupling inbound lead producers (WhatsApp, website forms, social inbox,
 * Track 3 ad lead sync) from CRM storage and any future external CRM adapter.
 */
interface CrmSyncPort
{
    public function upsertFromSignal(CrmSignal $signal): CrmContact;
}
