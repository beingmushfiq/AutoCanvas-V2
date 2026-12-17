<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Application;

use App\Modules\Growth\Application\ProviderCosts;
use App\Modules\WhatsApp\Domain\WaConversation;
use App\Modules\WhatsApp\Domain\WaMessage;
use App\Modules\WhatsApp\Domain\WaStatusEvent;
use App\Modules\WhatsApp\Domain\WaTemplate;
use App\Modules\WhatsApp\Jobs\SendWhatsAppMessage;
use App\Modules\WhatsApp\Providers\ProviderFailure;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Outbound messages (WHATSAPP_AUTOMATION.md §4): checked when requested and again just before
 * sending, one idempotency key per message, and the provider's acceptance is not treated as
 * delivery: statuses come from webhooks.
 */
final class Sender
{
    public function __construct(private readonly SendPolicy $policy, private readonly Providers $providers) {}

    /**
     * @param  list<string>  $variables
     *
     * @throws ApiException when the message may not be sent
     */
    public function queue(WaConversation $conversation, string $kind, ?string $body, ?WaTemplate $template, array $variables, string $origin, ?string $userId, string $key, ?string $campaignId = null, ?string $flowRunId = null): WaMessage
    {
        $blocker = $this->policy->blocker($conversation, $kind, $template, $origin);
        if ($blocker !== null) {
            throw new ApiException($blocker[0], $blocker[1], 422);
        }
        try {
            $message = WaMessage::query()->create([
                'workspace_id' => $conversation->workspace_id, 'conversation_id' => $conversation->id, 'direction' => 'out', 'kind' => $kind,
                'body' => $kind === 'template' && $template ? self::render($template->body, $variables) : $body,
                'template_id' => $template?->id, 'category' => $kind === 'template' ? $template?->category : 'service',
                'origin' => $origin, 'campaign_id' => $campaignId, 'flow_run_id' => $flowRunId, 'sent_by' => $userId,
                'status' => 'queued', 'idempotency_key' => $key, 'occurred_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return WaMessage::query()->where('idempotency_key', $key)->firstOrFail(); // already queued
        }
        $conversation->forceFill(['last_message_at' => now()])->save();
        SendWhatsAppMessage::dispatch($message->id, $variables);

        return $message;
    }

    /**
     * Runs in the job: re-checks, sends once, records the provider's id.
     *
     * @param  list<string>  $variables
     */
    public function deliver(string $messageId, array $variables): void
    {
        $message = WaMessage::query()->with(['conversation.number.account', 'conversation.contact'])->find($messageId);
        if ($message === null || $message->status !== 'queued') {
            return; // already handled
        }
        $conversation = $message->conversation;
        $template = $message->template_id ? WaTemplate::query()->find($message->template_id) : null;
        $blocker = $this->policy->blocker($conversation, $message->kind, $template, $message->origin);
        if ($blocker !== null) {
            $this->setStatus($message, 'blocked', $blocker[1]);

            return;
        }
        $number = $conversation->number;
        $provider = $this->providers->for($number->account->provider);
        try {
            $id = $message->kind === 'template' && $template
                ? $provider->sendTemplate($number, $conversation->contact->wa_id, $template, $variables)
                : $provider->sendText($number, $conversation->contact->wa_id, (string) $message->body);
        } catch (ProviderFailure $e) {
            $this->setStatus($message, 'failed', $e->getMessage());

            return;
        }
        $message->forceFill(['provider_message_id' => $id, 'status' => 'accepted'])->save();
        $provider->afterAccepted($number, $conversation->contact->wa_id, $id);
    }

    /** Statuses only move forward; a late "sent" never overwrites "read". */
    public function applyStatus(WaMessage $message, string $status, ?string $error, \DateTimeInterface $at): void
    {
        $rank = ['queued' => 0, 'accepted' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4, 'failed' => 5, 'blocked' => 5];
        WaStatusEvent::query()->create(['message_id' => $message->id, 'status' => $status, 'error' => $error, 'occurred_at' => $at, 'created_at' => now()]);
        if (($rank[$status] ?? 0) > ($rank[$message->status] ?? 0)) {
            $message->forceFill(['status' => $status, 'error' => $error])->save();
        }
        if (in_array($status, ['delivered', 'read'], true)) {
            // Recorded once per message for the estimated provider-cost ledger (D-168).
            ProviderCosts::whatsappDelivered($message);
        }
    }

    /** @param list<string> $variables */
    public static function render(string $body, array $variables): string
    {
        return (string) preg_replace_callback('/\{\{(\d+)\}\}/', fn (array $m): string => $variables[(int) $m[1] - 1] ?? $m[0], $body);
    }

    private function setStatus(WaMessage $message, string $status, string $error): void
    {
        $message->forceFill(['status' => $status, 'error' => $error])->save();
        WaStatusEvent::query()->create(['message_id' => $message->id, 'status' => $status, 'error' => $error, 'occurred_at' => now(), 'created_at' => now()]);
    }
}
