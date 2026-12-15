<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Application;

use App\Modules\WhatsApp\Providers\MetaCloudProvider;
use App\Modules\WhatsApp\Providers\SimulatedWhatsAppProvider;
use App\Modules\WhatsApp\Providers\WebhookRejected;
use App\Modules\WhatsApp\Providers\WhatsAppProvider;

final class Providers
{
    public function __construct(private readonly MetaCloudProvider $meta, private readonly SimulatedWhatsAppProvider $simulated) {}

    /** @throws WebhookRejected for an unknown or disabled provider */
    public function for(string $key): WhatsAppProvider
    {
        return match (true) {
            $key === 'meta' => $this->meta,
            $key === 'simulated' && config('whatsapp.provider') === 'simulated' => $this->simulated,
            default => throw new WebhookRejected("WhatsApp provider {$key} isn't available."),
        };
    }

    public function simulated(): SimulatedWhatsAppProvider
    {
        return $this->simulated;
    }
}
