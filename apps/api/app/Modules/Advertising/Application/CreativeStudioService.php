<?php

declare(strict_types=1);

namespace App\Modules\Advertising\Application;

use App\Modules\Advertising\Domain\AdvertisingCampaign;
use App\Modules\Advertising\Domain\AdvertisingCreative;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentStatus;
use App\Modules\Identity\Domain\User;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;

/**
 * Manages paid ad creatives (explicitly distinguishing dark ads from promoted organic posts),
 * enforces platform-specific copy/aspect-ratio validation without silent cropping,
 * and returns honestly labelled estimated placement previews.
 */
final class CreativeStudioService
{
    /** @var array<string, array{headline_max: int, primary_max: int, description_max: int, ratios: list<string>, placements: list<string>}> */
    private const LIMITS = [
        'meta' => [
            'headline_max' => 40,
            'primary_max' => 125,
            'description_max' => 30,
            'ratios' => ['1:1', '4:5', '9:16', '16:9'],
            'placements' => ['Facebook Feed', 'Instagram Feed', 'Instagram Stories', 'Instagram Reels'],
        ],
        'google' => [
            'headline_max' => 30,
            'primary_max' => 90,
            'description_max' => 90,
            'ratios' => ['1.91:1', '1:1', '4:5', '16:9'],
            'placements' => ['Google Search RSA', 'Google Display', 'YouTube'],
        ],
        'tiktok' => [
            'headline_max' => 100,
            'primary_max' => 100,
            'description_max' => 100,
            'ratios' => ['9:16', '1:1', '16:9'],
            'placements' => ['TikTok In-Feed', 'TikTok Smart+'],
        ],
        'linkedin' => [
            'headline_max' => 70,
            'primary_max' => 150,
            'description_max' => 100,
            'ratios' => ['1.91:1', '1:1', '4:5'],
            'placements' => ['LinkedIn Feed'],
        ],
    ];

    /** @param array<string, mixed> $input */
    public function createDarkAd(Workspace $workspace, User $actor, array $input): AdvertisingCreative
    {
        $campaignId = isset($input['campaign_id']) && is_string($input['campaign_id']) ? $input['campaign_id'] : null;
        if ($campaignId !== null && ! AdvertisingCampaign::query()->where('workspace_id', $workspace->id)->where('id', $campaignId)->exists()) {
            throw new ApiException('not_found', 'Campaign not found in this workspace.', 404);
        }

        $creative = AdvertisingCreative::query()->create([
            'workspace_id' => $workspace->id,
            'campaign_id' => $campaignId,
            'source_content_id' => null,
            'media_asset_id' => isset($input['media_asset_id']) && is_string($input['media_asset_id']) ? $input['media_asset_id'] : null,
            'provider' => (string) $input['provider'],
            'origin' => AdvertisingCreative::ORIGIN_DARK_AD,
            'format' => (string) $input['format'],
            'headline' => (string) $input['headline'],
            'primary_text' => isset($input['primary_text']) ? (string) $input['primary_text'] : null,
            'description' => isset($input['description']) ? (string) $input['description'] : null,
            'cta' => isset($input['cta']) ? (string) $input['cta'] : null,
            'destination_url' => isset($input['destination_url']) ? (string) $input['destination_url'] : null,
            'aspect_ratio' => isset($input['aspect_ratio']) ? (string) $input['aspect_ratio'] : null,
            'created_by' => $actor->id,
        ]);

        $this->validate($creative);

        AdvertisingAudit::record($workspace, $actor, 'advertising.creative_created', 'AdvertisingCreative', $creative->id, [
            'origin' => AdvertisingCreative::ORIGIN_DARK_AD,
            'provider' => $creative->provider,
        ]);

        return $creative;
    }

    /** @param array<string, mixed> $input */
    public function promoteOrganicPost(Workspace $workspace, User $actor, array $input): AdvertisingCreative
    {
        $post = ContentItem::query()
            ->where('workspace_id', $workspace->id)
            ->where('id', (string) $input['content_id'])
            ->first();
        if ($post === null) {
            throw new ApiException('not_found', 'Organic post not found in this workspace.', 404);
        }

        if (! in_array($post->status, [ContentStatus::PUBLISHED, ContentStatus::PARTIALLY_PUBLISHED], true)) {
            throw new ApiException(
                'advertising.post_not_eligible',
                "Only published organic posts can be promoted (current status: {$post->status}). Create an independent dark ad instead.",
                422,
                ['content_status' => $post->status],
            );
        }

        $campaignId = isset($input['campaign_id']) && is_string($input['campaign_id']) ? $input['campaign_id'] : null;
        if ($campaignId !== null && ! AdvertisingCampaign::query()->where('workspace_id', $workspace->id)->where('id', $campaignId)->exists()) {
            throw new ApiException('not_found', 'Campaign not found in this workspace.', 404);
        }

        $provider = (string) $input['provider'];
        $creative = AdvertisingCreative::query()->create([
            'workspace_id' => $workspace->id,
            'campaign_id' => $campaignId,
            'source_content_id' => $post->id,
            'provider' => $provider,
            'origin' => AdvertisingCreative::ORIGIN_PROMOTED_POST,
            'format' => $provider === 'tiktok' ? 'spark_ad' : 'image',
            'headline' => (string) $input['headline'],
            'primary_text' => isset($input['primary_text']) ? (string) $input['primary_text'] : $post->title,
            'cta' => isset($input['cta']) ? (string) $input['cta'] : null,
            'destination_url' => isset($input['destination_url']) ? (string) $input['destination_url'] : null,
            'native_metadata' => ['promoted_from_status' => $post->status],
            'created_by' => $actor->id,
        ]);

        $this->validate($creative);

        AdvertisingAudit::record($workspace, $actor, 'advertising.organic_post_promoted', 'AdvertisingCreative', $creative->id, [
            'source_content_id' => $post->id,
            'provider' => $provider,
        ]);

        return $creative;
    }

    public function validate(AdvertisingCreative $creative): AdvertisingCreative
    {
        $limits = self::LIMITS[$creative->provider] ?? self::LIMITS['meta'];
        $errors = [];
        $warnings = [];

        if (mb_strlen($creative->headline) > $limits['headline_max']) {
            $errors[] = "Headline exceeds {$creative->provider} limit of {$limits['headline_max']} characters.";
        }
        if ($creative->primary_text !== null && mb_strlen($creative->primary_text) > $limits['primary_max']) {
            $warnings[] = "Primary text exceeds recommended {$creative->provider} visible limit of {$limits['primary_max']} characters.";
        }
        if ($creative->description !== null && mb_strlen($creative->description) > $limits['description_max']) {
            $errors[] = "Description exceeds {$creative->provider} limit of {$limits['description_max']} characters.";
        }
        if ($creative->destination_url !== null && $creative->destination_url !== '' && ! preg_match('/^https?:\/\//i', $creative->destination_url)) {
            $errors[] = 'Destination URL must begin with https:// or http://.';
        }
        if ($creative->aspect_ratio !== null && $creative->aspect_ratio !== '' && ! in_array($creative->aspect_ratio, $limits['ratios'], true)) {
            $allowed = implode(', ', $limits['ratios']);
            $warnings[] = "Aspect ratio {$creative->aspect_ratio} may require safe-area adjustment for {$creative->provider} ({$allowed}). AutoCanvas never silently crops important content.";
        }

        $creative->validation_status = $errors === [] ? 'valid' : 'invalid';
        $creative->validation_errors = $errors;
        $creative->validation_warnings = $warnings;
        $creative->save();

        return $creative;
    }

    /** @return list<array<string, mixed>> */
    public function previews(AdvertisingCreative $creative): array
    {
        $limits = self::LIMITS[$creative->provider] ?? self::LIMITS['meta'];
        $out = [];
        foreach ($limits['placements'] as $placement) {
            $out[] = [
                'placement' => $placement,
                'aspect_ratio' => $creative->aspect_ratio ?? $limits['ratios'][0],
                'is_estimated' => true,
                'disclaimer' => 'Estimated layout preview — not an official provider render.',
                'headline' => $creative->headline,
                'primary_text' => $creative->primary_text,
                'description' => $creative->description,
                'cta' => $creative->cta,
                'destination_url' => $creative->destination_url,
            ];
        }

        return $out;
    }
}
