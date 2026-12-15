<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Providers;

use App\Modules\WhatsApp\Application\WhatsAppWebhooks;
use App\Modules\WhatsApp\Domain\WaAccount;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Modules\WhatsApp\Domain\WaTemplate;
use Illuminate\Support\Str;

/**
 * A stand-in for local development and tests. Nothing is sent to anyone. It answers like the
 * Cloud API and reports outcomes as signed webhooks in Cloud API format, processed by the same
 * pipeline as Meta's: messages are "delivered", templates are approved (or rejected when the name
 * contains "reject"), and inbound messages can be simulated.
 */
final class SimulatedWhatsAppProvider implements WhatsAppProvider
{
    public function key(): string
    {
        return 'simulated';
    }

    public function describeNumber(WaAccount $account, string $phoneNumberId, string $token): array
    {
        return ['display_number' => '+1 555 0100', 'verified_name' => $account->name, 'quality_rating' => 'GREEN', 'messaging_tier' => 'TIER_1K'];
    }

    public function sendText(WaNumber $number, string $to, string $body): string
    {
        return $this->accept($number, $to);
    }

    public function sendTemplate(WaNumber $number, string $to, WaTemplate $template, array $variables): string
    {
        return $this->accept($number, $to);
    }

    public function submitTemplate(WaTemplate $template): array
    {
        $id = 'sim_tpl_'.strtolower(Str::ulid()->toBase32());
        $rejected = str_contains($template->name, 'reject');
        $this->deliver($template->account->waba_id, [['field' => 'message_template_status_update', 'value' => array_filter([
            'event' => $rejected ? 'REJECTED' : 'APPROVED', 'message_template_id' => $id, 'message_template_name' => $template->name,
            'message_template_language' => $template->language, 'reason' => $rejected ? 'INVALID_FORMAT' : null,
        ])]]);

        return ['id' => $id, 'status' => 'pending'];
    }

    /** A customer writes to the business. */
    public function inbound(WaNumber $number, string $from, string $name, string $text): string
    {
        $id = 'wamid.SIM'.strtoupper(Str::random(24));
        $this->deliver($number->account->waba_id, [['field' => 'messages', 'value' => [
            'messaging_product' => 'whatsapp',
            'metadata' => ['display_phone_number' => $number->display_number, 'phone_number_id' => $number->phone_number_id],
            'contacts' => [['profile' => ['name' => $name], 'wa_id' => $from]],
            'messages' => [['from' => $from, 'id' => $id, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => $text]]],
        ]]]);

        return $id;
    }

    public function verifyWebhook(string $payload, array $headers): array
    {
        if (! hash_equals(self::sign($payload), substr($headers['x-hub-signature-256'] ?? '', 7))) {
            throw new WebhookRejected('Signature does not match.');
        }
        $data = json_decode($payload, true);
        if (! is_array($data) || ($data['object'] ?? null) !== 'whatsapp_business_account') {
            throw new WebhookRejected('Not a WhatsApp Business Account event.');
        }

        return $data;
    }

    public static function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, hash_hmac('sha256', 'whatsapp-simulated-provider', (string) config('app.key')));
    }

    private function accept(WaNumber $number, string $to): string
    {
        return 'wamid.SIM'.strtoupper(Str::random(24));
    }

    /** Once the message is recorded, the simulated network reports it sent and delivered. */
    public function afterAccepted(WaNumber $number, string $to, string $messageId): void
    {
        foreach (['sent', 'delivered'] as $status) {
            $this->deliver($number->account->waba_id, [['field' => 'messages', 'value' => [
                'messaging_product' => 'whatsapp',
                'metadata' => ['display_phone_number' => $number->display_number, 'phone_number_id' => $number->phone_number_id],
                'statuses' => [['id' => $messageId, 'status' => $status, 'timestamp' => (string) time(), 'recipient_id' => $to]],
            ]]]);
        }
    }

    /** @param list<array<string, mixed>> $changes */
    private function deliver(string $wabaId, array $changes): void
    {
        $payload = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => $wabaId, 'changes' => $changes]]]);
        app(WhatsAppWebhooks::class)->handle('simulated', $payload, ['x-hub-signature-256' => 'sha256='.self::sign($payload)]);
    }
}
