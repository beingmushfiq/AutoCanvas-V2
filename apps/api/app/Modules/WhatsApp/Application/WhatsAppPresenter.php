<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Application;

use App\Modules\Identity\Domain\User;
use App\Modules\WhatsApp\Domain\WaCampaign;
use App\Modules\WhatsApp\Domain\WaConsent;
use App\Modules\WhatsApp\Domain\WaContact;
use App\Modules\WhatsApp\Domain\WaConversation;
use App\Modules\WhatsApp\Domain\WaFlow;
use App\Modules\WhatsApp\Domain\WaFlowRun;
use App\Modules\WhatsApp\Domain\WaMessage;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Modules\WhatsApp\Domain\WaTemplate;
use App\Modules\WhatsApp\Domain\WaTemplateVersion;

final class WhatsAppPresenter
{
    public function __construct(private readonly Consent $consent) {}

    /** @return array<string, mixed> */
    public function number(WaNumber $n): array
    {
        $n->loadMissing('account');

        return [
            'id' => $n->id, 'display_number' => $n->display_number, 'verified_name' => $n->verified_name, 'quality_rating' => $n->quality_rating,
            'messaging_tier' => $n->messaging_tier, 'daily_limit' => config("whatsapp.tier_limits.{$n->messaging_tier}"), 'status' => $n->status, 'brand_id' => $n->brand_id,
            'account' => ['id' => $n->account->id, 'name' => $n->account->name, 'provider' => $n->account->provider, 'status' => $n->account->status, 'simulated' => $n->account->provider === 'simulated'],
        ];
    }

    /** @return array<string, mixed> */
    public function contact(WaContact $c, bool $detail = false): array
    {
        $current = $this->consent->current($c);
        $data = [
            'id' => $c->id, 'wa_id' => $c->wa_id, 'name' => $c->name, 'tags' => $c->tags, 'language' => $c->language,
            'suppressed' => $this->consent->isSuppressed($c->workspace_id, $c->wa_id),
            'consent' => (object) array_map(fn (WaConsent $r): string => $r->status, $current),
        ];
        if ($detail) {
            $data['consent_history'] = WaConsent::query()->where('contact_id', $c->id)->orderByDesc('occurred_at')->get()->map(fn (WaConsent $r): array => [
                'id' => $r->id, 'purpose' => $r->purpose, 'status' => $r->status, 'method' => $r->method, 'source' => $r->source, 'notice_version' => $r->notice_version,
                'evidence' => $r->evidence, 'recorded_by' => $r->recorded_by ? User::query()->whereKey($r->recorded_by)->value('name') : null, 'occurred_at' => $r->occurred_at->toIso8601String(),
            ])->all();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function conversation(WaConversation $c, bool $detail = false): array
    {
        $c->loadMissing(['contact', 'number']);
        $window = (int) config('whatsapp.service_window_hours');
        $last = WaMessage::query()->where('conversation_id', $c->id)->latest('occurred_at')->first();
        $data = [
            'id' => $c->id, 'status' => $c->status, 'control' => $c->control, 'review_reason' => $c->review_reason, 'unread' => $c->unread,
            'assigned_to' => $c->assigned_to ? ['id' => $c->assigned_to, 'name' => User::query()->whereKey($c->assigned_to)->value('name')] : null,
            'contact' => $this->contact($c->contact), 'number' => ['id' => $c->number->id, 'display_number' => $c->number->display_number],
            'window_open_until' => $c->last_inbound_at && $c->last_inbound_at->copy()->addHours($window)->isFuture() ? $c->last_inbound_at->copy()->addHours($window)->toIso8601String() : null,
            'last_message' => $last ? ['body' => mb_substr((string) $last->body, 0, 140), 'direction' => $last->direction, 'at' => $last->occurred_at->toIso8601String()] : null,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
        ];
        if ($detail) {
            $data['messages'] = WaMessage::query()->where('conversation_id', $c->id)->orderBy('occurred_at')->orderBy('created_at')->limit(500)->get()->map(fn (WaMessage $m): array => $this->message($m))->all();
            $run = WaFlowRun::query()->where('conversation_id', $c->id)->latest()->first();
            $data['flow'] = $run ? ['name' => WaFlow::query()->whereKey($run->flow_id)->value('name'), 'status' => $run->status, 'answers' => (object) $run->answers] : null;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function message(WaMessage $m): array
    {
        return [
            'id' => $m->id, 'direction' => $m->direction, 'kind' => $m->kind, 'body' => $m->body, 'category' => $m->category, 'origin' => $m->origin,
            'status' => $m->status, 'error' => $m->error, 'sent_by' => $m->sent_by ? User::query()->whereKey($m->sent_by)->value('name') : null,
            'at' => $m->occurred_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function template(WaTemplate $t, bool $detail = false): array
    {
        $data = [
            'id' => $t->id, 'account_id' => $t->account_id, 'name' => $t->name, 'language' => $t->language, 'category' => $t->category, 'body' => $t->body,
            'variable_count' => $t->variable_count, 'example' => $t->example, 'status' => $t->status, 'rejection_reason' => $t->rejection_reason,
            'version' => $t->version, 'submitted_at' => $t->submitted_at?->toIso8601String(),
        ];
        if ($detail) {
            $data['versions'] = WaTemplateVersion::query()->where('template_id', $t->id)->orderByDesc('version')->get()->map(fn (WaTemplateVersion $v): array => [
                'version' => $v->version, 'category' => $v->category, 'body' => $v->body, 'status' => $v->status, 'rejection_reason' => $v->rejection_reason, 'created_at' => $v->created_at->toIso8601String(),
            ])->all();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function flow(WaFlow $f): array
    {
        return [
            'id' => $f->id, 'phone_number_id' => $f->phone_number_id, 'name' => $f->name, 'status' => $f->status, 'version' => $f->version,
            'keywords' => $f->keywords, 'steps' => $f->steps,
            'runs' => ['total' => WaFlowRun::query()->where('flow_id', $f->id)->count(), 'handed_off' => WaFlowRun::query()->where('flow_id', $f->id)->where('status', 'handed_off')->count()],
        ];
    }

    /** @return array<string, mixed> */
    public function campaign(WaCampaign $c): array
    {
        $c->loadMissing('template');
        $counts = WaMessage::query()->where('campaign_id', $c->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n): int => (int) $n);

        return [
            'id' => $c->id, 'name' => $c->name, 'phone_number_id' => $c->phone_number_id, 'status' => $c->status, 'audience_tags' => $c->audience_tags,
            'variables' => $c->variables, 'summary' => $c->summary === null ? null : (object) $c->summary, 'launched_at' => $c->launched_at?->toIso8601String(),
            'template' => ['id' => $c->template->id, 'name' => $c->template->name, 'category' => $c->template->category, 'status' => $c->template->status, 'body' => $c->template->body, 'variable_count' => $c->template->variable_count],
            'delivery' => (object) $counts->all(),
        ];
    }
}
