<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\WhatsApp\Domain\WaContact;
use App\Modules\WhatsApp\Domain\WaConversation;
use App\Modules\WhatsApp\Domain\WaMessage;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Modules\WhatsApp\Domain\WaTemplate;
use App\Modules\WhatsApp\Domain\WaTemplateVersion;
use App\Modules\WhatsApp\Domain\WaWebhookEvent;
use App\Modules\WhatsApp\Providers\WebhookRejected;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Inbound webhooks (WHATSAPP_AUTOMATION.md §4): verify, record each change once, resolve the number
 * and contact, apply opt-out keywords before anything else, then hand the conversation to its flow
 * if automation is in control. Statuses and template reviews update what they refer to.
 */
final class WhatsAppWebhooks
{
    public function __construct(
        private readonly Providers $providers,
        private readonly Consent $consent,
        private readonly Sender $sender,
        private readonly FlowEngine $flows,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @param  array<string, string>  $headers  lower-cased
     * @return array{applied: int, duplicate: int, ignored: int}
     *
     * @throws WebhookRejected
     */
    public function handle(string $provider, string $payload, array $headers): array
    {
        $data = $this->providers->for($provider)->verifyWebhook($payload, $headers);
        $result = ['applied' => 0, 'duplicate' => 0, 'ignored' => 0];
        foreach ((array) ($data['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];
                $field = (string) ($change['field'] ?? '');
                if ($field === 'message_template_status_update') {
                    $key = 'tpl:'.($value['message_template_id'] ?? '').':'.($value['event'] ?? '').':'.md5((string) json_encode($value));
                    $result[$this->once($provider, $key, 'template', fn () => $this->templateStatus((string) ($entry['id'] ?? ''), $value))]++;

                    continue;
                }
                if ($field !== 'messages') {
                    $result['ignored']++;

                    continue;
                }
                $number = WaNumber::query()->with('account')->where('phone_number_id', (string) ($value['metadata']['phone_number_id'] ?? ''))->first();
                if ($number === null) {
                    $result['ignored']++;

                    continue;
                }
                $names = [];
                foreach ((array) ($value['contacts'] ?? []) as $c) {
                    $names[(string) ($c['wa_id'] ?? '')] = (string) ($c['profile']['name'] ?? '');
                }
                foreach ((array) ($value['messages'] ?? []) as $m) {
                    $result[$this->once($provider, 'msg:'.($m['id'] ?? ''), 'message', fn () => $this->inbound($number, (array) $m, $names[(string) ($m['from'] ?? '')] ?? null), $number->workspace_id)]++;
                }
                foreach ((array) ($value['statuses'] ?? []) as $s) {
                    $result[$this->once($provider, 'status:'.($s['id'] ?? '').':'.($s['status'] ?? ''), 'status', fn () => $this->status((array) $s), $number->workspace_id)]++;
                }
            }
        }

        return $result;
    }

    /**
     * Records the change once; a repeat delivery is answered without effect.
     *
     * @return 'applied'|'duplicate'|'ignored'
     */
    private function once(string $provider, string $key, string $kind, \Closure $apply, ?string $workspaceId = null): string
    {
        try {
            $event = WaWebhookEvent::query()->create(['provider' => $provider, 'event_key' => mb_substr($key, 0, 191), 'kind' => $kind, 'workspace_id' => $workspaceId, 'received_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }
        $outcome = DB::transaction(fn (): string => (string) $apply());
        $event->forceFill(['outcome' => $outcome])->save();

        return $outcome === 'applied' ? 'applied' : 'ignored';
    }

    /** @param array<string, mixed> $m */
    private function inbound(WaNumber $number, array $m, ?string $name): string
    {
        $from = preg_replace('/\D/', '', (string) ($m['from'] ?? '')) ?? '';
        if ($from === '') {
            return 'ignored';
        }
        $workspace = Workspace::query()->findOrFail($number->workspace_id);
        $contact = WaContact::query()->firstOrCreate(['workspace_id' => $workspace->id, 'wa_id' => $from], ['name' => $name ?: null, 'tags' => []]);
        if ($contact->name === null && $name) {
            $contact->forceFill(['name' => $name])->save();
        }
        $conversation = WaConversation::query()->firstOrNew(['phone_number_id' => $number->id, 'contact_id' => $contact->id], ['workspace_id' => $workspace->id]);
        if (! $conversation->exists) {
            // New conversations start with automation when a flow could answer, otherwise with people.
            $conversation->control = $this->flows->hasActiveFlow($number) ? 'automation' : 'human';
        }
        $at = CarbonImmutable::createFromTimestamp((int) ($m['timestamp'] ?? time()), 'UTC');
        $text = (string) ($m['text']['body'] ?? $m['button']['text'] ?? $m['interactive']['button_reply']['title'] ?? '');
        $conversation->forceFill(['status' => 'open', 'last_inbound_at' => $at, 'last_message_at' => $at, 'unread' => $conversation->unread + 1])->save();
        WaMessage::query()->create([
            'workspace_id' => $workspace->id, 'conversation_id' => $conversation->id, 'direction' => 'in', 'kind' => isset($m['text']) ? 'text' : 'other',
            'body' => $text !== '' ? mb_substr($text, 0, 4096) : '['.(string) ($m['type'] ?? 'message').']', 'category' => 'service', 'origin' => 'customer',
            'status' => 'received', 'provider_message_id' => (string) ($m['id'] ?? ''), 'occurred_at' => $at,
        ]);
        $conversation->setRelation('number', $number);
        $conversation->setRelation('contact', $contact);

        // Opt-out first: it stops every message, including the flow that would otherwise answer.
        $normalized = strtolower(trim($text, " \t\n\r\0\x0B.!"));
        if (in_array($normalized, (array) config('whatsapp.opt_out_keywords'), true)) {
            $this->consent->optOut($workspace, $contact, 'inbound_keyword', 'Replied "'.mb_substr($text, 0, 40).'" ('.(string) ($m['id'] ?? '').')');
            $this->flows->stop($conversation, 'opted_out');
            $this->sender->queue($conversation, 'text', 'You won\'t receive more messages from '.($number->verified_name ?? 'us').'. Reply START to opt back in.', null, [], 'system', null, 'optout:'.(string) ($m['id'] ?? ''));

            return 'applied';
        }
        if (in_array($normalized, (array) config('whatsapp.opt_in_keywords'), true)) {
            $this->consent->unsuppress($workspace, $contact);
            $this->consent->record($workspace, $contact, ['purpose' => 'marketing', 'status' => 'granted', 'method' => 'inbound_keyword', 'evidence' => 'Replied "'.mb_substr($text, 0, 40).'" ('.(string) ($m['id'] ?? '').')'], null);

            return 'applied';
        }
        foreach ((array) config('whatsapp.possible_opt_out_patterns') as $pattern) {
            if (is_string($pattern) && preg_match($pattern, $text) === 1) {
                // Natural-language opt-outs go to a person to confirm, and automation pauses.
                $conversation->forceFill(['review_reason' => 'This may be a request to stop messages. Check and suppress if so.', 'control' => 'human'])->save();
                $this->flows->stop($conversation, 'needs_review');
                $this->audit->record('whatsapp.possible_opt_out', $workspace, $conversation);

                return 'applied';
            }
        }

        $this->flows->onInbound($conversation, $text);

        return 'applied';
    }

    /** @param array<string, mixed> $s */
    private function status(array $s): string
    {
        $message = WaMessage::query()->where('provider_message_id', (string) ($s['id'] ?? ''))->first();
        $status = (string) ($s['status'] ?? '');
        if ($message === null || ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
            return 'ignored';
        }
        $error = is_array($s['errors'][0] ?? null) ? (string) ($s['errors'][0]['title'] ?? $s['errors'][0]['message'] ?? 'Failed') : null;
        $this->sender->applyStatus($message, $status, $error, CarbonImmutable::createFromTimestamp((int) ($s['timestamp'] ?? time()), 'UTC'));

        return 'applied';
    }

    /** @param array<string, mixed> $v */
    private function templateStatus(string $wabaId, array $v): string
    {
        $template = WaTemplate::query()->where('provider_template_id', (string) ($v['message_template_id'] ?? ''))->first()
            ?? WaTemplate::query()->whereHas('account', fn ($q) => $q->where('waba_id', $wabaId))
                ->where('name', (string) ($v['message_template_name'] ?? ''))->where('language', (string) ($v['message_template_language'] ?? ''))->first();
        if ($template === null) {
            return 'ignored';
        }
        $status = match (strtoupper((string) ($v['event'] ?? ''))) {
            'APPROVED' => 'approved', 'REJECTED' => 'rejected', 'PAUSED' => 'paused', 'DISABLED' => 'disabled', 'PENDING' => 'pending', default => null,
        };
        if ($status === null) {
            return 'ignored';
        }
        $template->forceFill([
            'status' => $status, 'rejection_reason' => $status === 'rejected' ? (string) ($v['reason'] ?? 'Rejected') : null,
            'provider_template_id' => $template->provider_template_id ?? (string) ($v['message_template_id'] ?? ''),
        ])->save();
        WaTemplateVersion::query()->where('template_id', $template->id)->where('version', $template->version)->update(['status' => $status, 'rejection_reason' => $template->rejection_reason]);
        $this->audit->record('whatsapp.template_'.$status, Workspace::query()->find($template->workspace_id), $template, ['reason' => $template->rejection_reason]);

        return 'applied';
    }
}
