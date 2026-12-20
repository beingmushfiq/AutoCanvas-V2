<?php

declare(strict_types=1);

namespace App\Modules\Crm\Application;

use App\Modules\Crm\Domain\CrmContact;
use App\Modules\Crm\Domain\CrmContactIdentity;
use App\Modules\Crm\Domain\CrmDeal;
use App\Modules\Crm\Domain\CrmTimelineEvent;

/**
 * Deterministic, evidence-grounded lead scorer (0–100).
 * Every point is backed by an observable signal stored in score_factors.
 */
final class LeadScorer
{
    /** @return array{score: int, factors: list<array{signal: string, points: int, detail: string}>} */
    public static function evaluate(CrmContact $contact): array
    {
        $score = 0;
        $factors = [];

        if ($contact->email_normalized !== null) {
            $score += 10;
            $factors[] = ['signal' => 'verified_email_format', 'points' => 10, 'detail' => 'Contact has a normalized email address.'];
        }
        if ($contact->phone_e164 !== null) {
            $score += 10;
            $factors[] = ['signal' => 'phone_present', 'points' => 10, 'detail' => 'Contact has a reachable E.164 phone number.'];
        }
        if ($contact->consent_marketing) {
            $score += 10;
            $factors[] = ['signal' => 'marketing_consent', 'points' => 10, 'detail' => 'Explicit marketing consent recorded.'];
        }
        if ($contact->attribution !== null && $contact->attribution !== []) {
            $score += 10;
            $factors[] = ['signal' => 'campaign_attribution', 'points' => 10, 'detail' => 'Attribution metadata links this contact to a campaign or source.'];
        }

        $channels = CrmContactIdentity::query()->where('contact_id', $contact->id)->distinct('channel')->count('channel');
        if ($channels >= 2) {
            $pts = min(20, $channels * 10);
            $score += $pts;
            $factors[] = ['signal' => 'multi_channel_identity', 'points' => $pts, 'detail' => "Linked across {$channels} distinct channels."];
        }

        $events = CrmTimelineEvent::query()->where('contact_id', $contact->id)->count();
        if ($events > 0) {
            $pts = min(20, $events * 5);
            $score += $pts;
            $factors[] = ['signal' => 'timeline_activity', 'points' => $pts, 'detail' => "{$events} recorded interaction event(s)."];
        }

        $openDeals = CrmDeal::query()->where('contact_id', $contact->id)->where('status', 'open')->count();
        if ($openDeals > 0) {
            $score += 20;
            $factors[] = ['signal' => 'open_deal', 'points' => 20, 'detail' => "{$openDeals} active open deal(s) in pipeline."];
        }

        return ['score' => min(100, $score), 'factors' => $factors];
    }

    public static function recompute(CrmContact $contact): CrmContact
    {
        $result = self::evaluate($contact);
        $contact->forceFill(['score' => $result['score'], 'score_factors' => $result['factors']])->save();

        return $contact;
    }
}
