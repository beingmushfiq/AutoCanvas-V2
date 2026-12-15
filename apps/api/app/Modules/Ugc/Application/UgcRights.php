<?php

declare(strict_types=1);

namespace App\Modules\Ugc\Application;

use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Ugc\Domain\UgcDeliverable;
use App\Modules\Ugc\Domain\UgcRightsGrant;
use Carbon\CarbonInterface;

/**
 * Whether licensed creator content may be used for a given post (UGC_CREATION.md §3, §8): a valid
 * licence must cover the channel and the date, and the required disclosure must be in the text.
 */
final class UgcRights
{
    public function activeGrant(string $campaignId, string $creatorId): ?UgcRightsGrant
    {
        return UgcRightsGrant::query()->where('campaign_id', $campaignId)->where('creator_id', $creatorId)
            ->where('status', 'active')->latest('accepted_at')->first();
    }

    public static function isCurrent(UgcRightsGrant $grant, CarbonInterface $at): bool
    {
        return $grant->status === 'active' && ! $at->lt($grant->starts_on->copy()->startOfDay()) && ! $at->gt($grant->ends_on->copy()->endOfDay());
    }

    /**
     * Issues for using this asset in a post to one channel at a time, with the post's text.
     *
     * @return list<array{code: string, severity: string, message: string}>
     */
    public function issuesFor(MediaAsset $asset, string $channel, string $text, CarbonInterface $at): array
    {
        if ($asset->ugc_deliverable_id === null) {
            return [];
        }
        $deliverable = UgcDeliverable::query()->find($asset->ugc_deliverable_id);
        $grant = $deliverable ? $this->activeGrant($deliverable->campaign_id, $deliverable->creator_id) : null;
        $name = "\"{$asset->filename}\"";
        if ($grant === null) {
            return [self::error('ugc.rights_missing', "No active licence covers {$name}. Renew or record the creator's licence in UGC before using it.")];
        }
        $issues = [];
        if ($at->lt($grant->starts_on->copy()->startOfDay())) {
            $issues[] = self::error('ugc.rights_not_started', "The licence for {$name} starts on {$grant->starts_on->toDateString()}.");
        } elseif ($at->gt($grant->ends_on->copy()->endOfDay())) {
            $issues[] = self::error('ugc.rights_expired', "The licence for {$name} ended on {$grant->ends_on->toDateString()}. Renew it before using the content.");
        }
        if (! in_array($channel, $grant->channels, true)) {
            $label = (string) config("ugc.channels.{$channel}", $channel);
            $issues[] = self::error('ugc.rights_channel', "The licence for {$name} doesn't include {$label}.");
        }
        if (! in_array('worldwide', $grant->territories, true)) {
            $issues[] = ['code' => 'ugc.rights_territory', 'severity' => 'warning', 'message' => "The licence for {$name} covers only ".implode(', ', $grant->territories).'. Make sure this account targets those places.'];
        }
        $disclosure = trim((string) $asset->disclosure);
        if ($disclosure !== '' && ! str_contains(mb_strtolower($text), mb_strtolower($disclosure))) {
            $issues[] = self::error('ugc.disclosure_missing', "Add \"{$disclosure}\" to the text: it's required when using {$name}.");
        }

        return $issues;
    }

    /** @return array{code: string, severity: string, message: string} */
    private static function error(string $code, string $message): array
    {
        return ['code' => $code, 'severity' => 'error', 'message' => $message];
    }
}
