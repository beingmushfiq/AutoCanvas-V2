<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Providers;

use App\Modules\WhatsApp\Domain\WaAccount;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Modules\WhatsApp\Domain\WaTemplate;

/**
 * The WhatsApp Business Platform behind one interface. Outcomes (delivery, template approval,
 * inbound messages) arrive only as signed webhooks in Cloud API format, for both providers.
 */
interface WhatsAppProvider
{
    public function key(): string;

    /**
     * Confirms the number exists and the token can use it.
     *
     * @return array{display_number: string, verified_name: string|null, quality_rating: string, messaging_tier: string}
     *
     * @throws ProviderFailure
     */
    public function describeNumber(WaAccount $account, string $phoneNumberId, string $token): array;

    /** @throws ProviderFailure */
    public function sendText(WaNumber $number, string $to, string $body): string;

    /**
     * @param  list<string>  $variables
     *
     * @throws ProviderFailure
     */
    public function sendTemplate(WaNumber $number, string $to, WaTemplate $template, array $variables): string;

    /** Called once a sent message is recorded (the simulated provider reports delivery here). */
    public function afterAccepted(WaNumber $number, string $to, string $messageId): void;

    /**
     * Submits a template for review.
     *
     * @return array{id: string, status: string}
     *
     * @throws ProviderFailure
     */
    public function submitTemplate(WaTemplate $template): array;

    /**
     * Verifies the signature and returns the decoded Cloud API payload.
     *
     * @param  array<string, string>  $headers  lower-cased
     * @return array<string, mixed>
     *
     * @throws WebhookRejected
     */
    public function verifyWebhook(string $payload, array $headers): array;
}
