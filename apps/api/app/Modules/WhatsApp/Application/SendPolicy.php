<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Application;

use App\Modules\WhatsApp\Domain\WaConversation;
use App\Modules\WhatsApp\Domain\WaMessage;
use App\Modules\WhatsApp\Domain\WaTemplate;

/**
 * Checked when a message is requested and again just before it is sent (WHATSAPP_AUTOMATION.md
 * §3, §9): number usable, not suppressed, automation not overriding a person, the customer-service
 * window for free text, an approved template with consent for its category, the number's daily
 * limit, and quality for marketing.
 */
final class SendPolicy
{
    public function __construct(private readonly Consent $consent) {}

    /**
     * @return array{string, string}|null [code, explanation] of the first reason not to send
     */
    public function blocker(WaConversation $conversation, string $kind, ?WaTemplate $template, string $origin): ?array
    {
        $number = $conversation->number;
        $contact = $conversation->contact;
        if ($number->status !== 'active' || $number->account->status !== 'connected') {
            return ['whatsapp.number_unavailable', 'This WhatsApp number isn\'t connected.'];
        }
        if ($origin !== 'system' && $this->consent->isSuppressed($conversation->workspace_id, $contact->wa_id)) {
            return ['whatsapp.suppressed', 'This person opted out or was suppressed. Nothing can be sent to them.'];
        }
        if ($origin === 'flow' && $conversation->control !== 'automation') {
            return ['whatsapp.human_control', 'A person has taken over this conversation, so automation can\'t reply.'];
        }
        if ($kind === 'text') {
            $window = (int) config('whatsapp.service_window_hours');
            if ($conversation->last_inbound_at === null || $conversation->last_inbound_at->lt(now()->subHours($window))) {
                return ['whatsapp.window_closed', "Free-text replies are only possible within {$window} hours of the customer's last message. Send an approved template instead."];
            }

            return null;
        }
        if ($template === null || $template->status !== 'approved') {
            return ['whatsapp.template_not_approved', 'Only approved templates can be sent.'];
        }
        if ($template->account_id !== $number->account_id) {
            return ['whatsapp.template_not_approved', 'This template belongs to another WhatsApp account.'];
        }
        if (! $this->consent->has($contact, $template->category)) {
            return ['whatsapp.no_consent', "There's no recorded consent from this person for {$template->category} messages."];
        }
        $limit = config("whatsapp.tier_limits.{$number->messaging_tier}");
        if (is_int($limit)) {
            $used = WaMessage::query()->where('kind', 'template')->whereIn('status', ['queued', 'accepted', 'sent', 'delivered', 'read'])
                ->where('occurred_at', '>=', now()->subDay())
                ->whereHas('conversation', fn ($q) => $q->where('phone_number_id', $number->id))->count();
            if ($used >= $limit) {
                return ['whatsapp.limit_reached', "This number has reached its limit of {$limit} business-initiated messages in 24 hours."];
            }
        }
        if ($template->category === 'marketing' && $number->quality_rating === 'RED') {
            return ['whatsapp.quality_low', 'This number\'s quality rating is low, so marketing messages are paused.'];
        }

        return null;
    }
}
