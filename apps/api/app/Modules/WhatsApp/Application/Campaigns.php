<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\WhatsApp\Domain\WaCampaign;
use App\Modules\WhatsApp\Domain\WaContact;
use App\Modules\WhatsApp\Domain\WaConversation;
use App\Modules\WhatsApp\Domain\WaMessage;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Collection;

/**
 * Template broadcasts to consented audiences (WHATSAPP_AUTOMATION.md §2, §9): the preview reports
 * eligible, no-consent, suppressed, recently messaged and invalid recipients before launch; every
 * message is checked again when it is sent.
 */
final class Campaigns
{
    public function __construct(private readonly Consent $consent, private readonly Sender $sender, private readonly AuditLog $audit) {}

    /** @return array{eligible: int, no_consent: int, suppressed: int, recently_messaged: int, invalid: int, sample: list<string>} */
    public function preview(WaCampaign $campaign): array
    {
        $groups = $this->classify($campaign);

        return [
            'eligible' => count($groups['eligible']), 'no_consent' => count($groups['no_consent']), 'suppressed' => count($groups['suppressed']),
            'recently_messaged' => count($groups['recently_messaged']), 'invalid' => count($groups['invalid']),
            'sample' => array_slice(array_map(fn (WaContact $c): string => $c->name ?? '+'.$c->wa_id, $groups['eligible']), 0, 5),
        ];
    }

    public function launch(WorkspaceContext $ctx, WaCampaign $campaign): WaCampaign
    {
        if ($campaign->status !== 'draft') {
            throw new ApiException('whatsapp.campaign_launched', 'This campaign was already sent.', 409);
        }
        if ($campaign->template->status !== 'approved') {
            throw new ApiException('whatsapp.template_not_approved', 'The template must be approved before launch.', 422);
        }
        if (count($campaign->variables) < $campaign->template->variable_count) {
            throw new ApiException('validation_failed', 'Fill in every template variable.', 422, ['fields' => ['variables' => ['Fill in every variable.']]]);
        }
        $groups = $this->classify($campaign);
        $campaign->forceFill(['status' => 'sending', 'launched_at' => now(), 'launched_by' => $ctx->user->id, 'summary' => [
            'eligible' => count($groups['eligible']), 'no_consent' => count($groups['no_consent']), 'suppressed' => count($groups['suppressed']),
            'recently_messaged' => count($groups['recently_messaged']), 'invalid' => count($groups['invalid']),
        ]])->save();
        $this->audit->record('whatsapp.campaign_launched', $ctx->workspace, $campaign, $campaign->summary ?? [], $ctx->user);
        $blocked = 0;
        foreach ($groups['eligible'] as $contact) {
            try {
                $this->sender->queue($this->conversation($campaign, $contact), 'template', null, $campaign->template, $campaign->variables, 'campaign', $ctx->user->id, "campaign:{$campaign->id}:{$contact->id}", campaignId: $campaign->id);
            } catch (ApiException) {
                $blocked++; // re-checked at send time and refused (e.g. the daily limit was reached)
            }
        }
        $campaign->forceFill(['status' => 'sent', 'summary' => ($campaign->summary ?? []) + ['blocked_at_send' => $blocked]])->save();

        return $campaign;
    }

    /** One test message to a contact, under the same rules. */
    public function test(WorkspaceContext $ctx, WaCampaign $campaign, WaContact $contact): WaMessage
    {
        return $this->sender->queue($this->conversation($campaign, $contact), 'template', null, $campaign->template, $campaign->variables, 'campaign', $ctx->user->id, "campaign-test:{$campaign->id}:{$contact->id}:".now()->timestamp, campaignId: $campaign->id);
    }

    /** @return array{eligible: list<WaContact>, no_consent: list<WaContact>, suppressed: list<WaContact>, recently_messaged: list<WaContact>, invalid: list<WaContact>} */
    private function classify(WaCampaign $campaign): array
    {
        $groups = ['eligible' => [], 'no_consent' => [], 'suppressed' => [], 'recently_messaged' => [], 'invalid' => []];
        $since = now()->subDays((int) config('whatsapp.campaign_frequency_days'));
        /** @var Collection<int, WaContact> $contacts */
        $contacts = WaContact::query()->where('workspace_id', $campaign->workspace_id)->orderBy('created_at')->get();
        foreach ($contacts as $contact) {
            if ($campaign->audience_tags !== [] && array_intersect($campaign->audience_tags, $contact->tags) === []) {
                continue;
            }
            $group = match (true) {
                preg_match('/^\d{8,15}$/', $contact->wa_id) !== 1 => 'invalid',
                $this->consent->isSuppressed($campaign->workspace_id, $contact->wa_id) => 'suppressed',
                ! $this->consent->has($contact, $campaign->template->category) => 'no_consent',
                $campaign->template->category === 'marketing' && WaMessage::query()->where('category', 'marketing')->where('origin', 'campaign')
                    ->where('occurred_at', '>=', $since)->whereNotIn('status', ['blocked', 'failed'])
                    ->whereHas('conversation', fn ($q) => $q->where('contact_id', $contact->id))->exists() => 'recently_messaged',
                default => 'eligible',
            };
            $groups[$group][] = $contact;
        }

        return $groups;
    }

    private function conversation(WaCampaign $campaign, WaContact $contact): WaConversation
    {
        $conversation = WaConversation::query()->firstOrCreate(
            ['phone_number_id' => $campaign->phone_number_id, 'contact_id' => $contact->id],
            ['workspace_id' => $campaign->workspace_id, 'control' => 'human', 'status' => 'open'],
        );
        $conversation->setRelation('number', $campaign->number->loadMissing('account'));
        $conversation->setRelation('contact', $contact);

        return $conversation;
    }
}
