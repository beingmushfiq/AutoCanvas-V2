<?php

declare(strict_types=1);

namespace App\Modules\Crm\Application;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Crm\Domain\CrmContact;
use App\Modules\Crm\Domain\CrmContactIdentity;
use App\Modules\Crm\Domain\CrmDeal;
use App\Modules\Crm\Domain\CrmPipeline;
use App\Modules\Crm\Domain\CrmTimelineEvent;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\DB;

final class CrmService
{
    public function __construct(private readonly AuditLog $audit) {}

    public function ensureDefaultPipeline(string $workspaceId): CrmPipeline
    {
        $existing = CrmPipeline::query()->where('workspace_id', $workspaceId)->orderByDesc('is_default')->first();
        if ($existing !== null) {
            return $existing;
        }

        return CrmPipeline::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Sales Pipeline',
            'is_default' => true,
            'stages' => [
                ['key' => 'lead', 'label' => 'New Lead', 'won' => false, 'lost' => false],
                ['key' => 'qualified', 'label' => 'Qualified', 'won' => false, 'lost' => false],
                ['key' => 'proposal', 'label' => 'Proposal Sent', 'won' => false, 'lost' => false],
                ['key' => 'won', 'label' => 'Won', 'won' => true, 'lost' => false],
                ['key' => 'lost', 'label' => 'Lost', 'won' => false, 'lost' => true],
            ],
        ]);
    }

    /** Non-destructive manual merge: re-points identities, deals, and timeline to the canonical contact. */
    public function merge(WorkspaceContext $ctx, CrmContact $target, CrmContact $source): CrmContact
    {
        if ($target->id === $source->id) {
            throw new ApiException('validation_failed', 'Cannot merge a contact into itself.', 422);
        }
        if ($source->merged_into_id !== null) {
            throw new ApiException('crm.already_merged', 'Source contact was already merged.', 409);
        }

        return DB::transaction(function () use ($ctx, $target, $source): CrmContact {
            CrmContactIdentity::query()->where('workspace_id', $ctx->workspace->id)->where('contact_id', $source->id)
                ->update(['contact_id' => $target->id]);
            CrmDeal::query()->where('workspace_id', $ctx->workspace->id)->where('contact_id', $source->id)
                ->update(['contact_id' => $target->id]);
            CrmTimelineEvent::query()->where('workspace_id', $ctx->workspace->id)->where('contact_id', $source->id)
                ->update(['contact_id' => $target->id]);

            $targetFill = [];
            if ($target->email_normalized === null && $source->email_normalized !== null) {
                $targetFill['email_normalized'] = $source->email_normalized;
            }
            if ($target->phone_e164 === null && $source->phone_e164 !== null) {
                $targetFill['phone_e164'] = $source->phone_e164;
            }
            if ($target->company_id === null && $source->company_id !== null) {
                $targetFill['company_id'] = $source->company_id;
            }
            if ($source->consent_marketing && ! $target->consent_marketing) {
                $targetFill['consent_marketing'] = true;
            }

            // Free unique email/phone on merged source before assigning to target.
            $source->forceFill(['email_normalized' => null, 'phone_e164' => null, 'merged_into_id' => $target->id])->save();
            if ($targetFill !== []) {
                $target->forceFill($targetFill)->save();
            }

            CrmTimelineEvent::query()->create([
                'workspace_id' => $ctx->workspace->id,
                'contact_id' => $target->id,
                'type' => 'merged',
                'source' => 'crm',
                'summary' => "Merged duplicate contact {$source->full_name} into this record.",
                'actor_id' => $ctx->user->id,
                'occurred_at' => now(),
            ]);

            $this->audit->record('crm.contact_merged', $ctx->workspace, $target, ['source_contact_id' => $source->id], $ctx->user);

            return LeadScorer::recompute($target->refresh());
        });
    }

    /**
     * Generates an evidence-grounded summary and next-best-action using ONLY redacted metadata.
     * Raw email addresses and phone numbers are never included.
     *
     * @return array{score: int, factors: list<string>, summary: string, next_action: string, pii_redacted: bool}
     */
    public function redactedBrief(CrmContact $contact): array
    {
        $eval = LeadScorer::evaluate($contact);
        $contact->forceFill(['score' => $eval['score'], 'score_factors' => $eval['factors']])->save();

        $factorLines = array_map(fn (array $f): string => "+{$f['points']} ({$f['signal']}): {$f['detail']}", $eval['factors']);
        $openDeals = CrmDeal::query()->where('contact_id', $contact->id)->where('status', 'open')->count();
        $recentEvents = CrmTimelineEvent::query()->where('contact_id', $contact->id)->count();

        $nextAction = match (true) {
            $openDeals > 0 && $eval['score'] >= 50 => 'Prioritize follow-up on the active deal and confirm decision timeline.',
            $recentEvents === 0 => 'Log an initial discovery call or outreach note to establish engagement history.',
            ! $contact->consent_marketing => 'Confirm explicit communication consent before sending marketing follow-ups.',
            $eval['score'] >= 40 => 'Qualify budget and authority to convert this contact into a pipeline deal.',
            default => 'Continue nurturing via relevant content and capture missing contact channel context.',
        };

        return [
            'score' => $eval['score'],
            'factors' => $factorLines,
            'summary' => "Lifecycle: {$contact->lifecycle}. Score: {$eval['score']}/100 based on ".count($eval['factors'])." observed signal(s), {$recentEvents} timeline event(s), and {$openDeals} open deal(s). Email and phone were redacted before evaluation.",
            'next_action' => $nextAction,
            'pii_redacted' => true,
        ];
    }
}
