<?php

declare(strict_types=1);

namespace App\Modules\Content\Application;

use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentVersion;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\PublishingConnector;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\Ugc\Application\UgcRights;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Checks a version against every destination before review, approval, scheduling and again
 * immediately before publishing (API_CONTRACT.md §5). Issues are plain-language and per account.
 */
final class ContentValidator
{
    public function __construct(private readonly ConnectorRegistry $registry, private readonly UgcRights $ugcRights) {}

    /**
     * @return array{general: list<array{code: string, severity: string, message: string}>, destinations: array<string, list<array{code: string, severity: string, message: string}>>}
     */
    public function validate(ContentItem $item, ContentVersion $version, ?CarbonInterface $at = null): array
    {
        $general = [];
        $accountIds = $version->accountIds();
        if ($accountIds === []) {
            $general[] = self::issue('content.no_destinations', 'Choose at least one account to publish to.');
        }

        /** @var Collection<string, MediaAsset> $media */
        $media = MediaAsset::query()->withTrashed()->where('workspace_id', $item->workspace_id)
            ->whereIn('id', $version->body['media_asset_ids'])->get()->keyBy('id');
        foreach ($version->body['media_asset_ids'] as $id) {
            $asset = $media->get($id);
            $general = [...$general, ...match (true) {
                $asset === null || $asset->trashed() => [self::issue('media.missing', 'An attached image was deleted. Remove it from the post.')],
                $asset->origin !== 'library' => [self::issue('media.not_in_library', "\"{$asset->filename}\" isn't in the content library.")],
                $asset->status !== MediaAsset::READY => [self::issue('media.not_ready', "\"{$asset->filename}\" isn't ready to use.")],
                $asset->rights_status === 'unknown' => [self::issue('media.rights_unknown', "Confirm usage rights for \"{$asset->filename}\" in the Content Library before publishing.")],
                default => [],
            }];
        }

        /** @var Collection<string, SocialAccount> $accounts */
        $accounts = SocialAccount::query()->where('workspace_id', $item->workspace_id)
            ->whereIn('id', $accountIds)->with(['connection', 'capabilities'])->get()->keyBy('id');
        $mediaCount = count($version->body['media_asset_ids']);

        $destinations = [];
        foreach ($accountIds as $accountId) {
            $destinations[$accountId] = $this->forAccount($accounts->get($accountId), $item, $version->textFor($accountId), $mediaCount);
            // Licensed creator content: the licence must cover this channel on the publishing date.
            $account = $accounts->get($accountId);
            foreach ($media as $asset) {
                if ($account !== null && ! $asset->trashed()) {
                    $destinations[$accountId] = [...$destinations[$accountId], ...$this->ugcRights->issuesFor($asset, $account->provider_key, $version->textFor($accountId), $at ?? now())];
                }
            }
        }

        return ['general' => $general, 'destinations' => $destinations];
    }

    /** @param array{general: list<array<string, string>>, destinations: array<string, list<array<string, string>>>} $result */
    public static function hasErrors(array $result): bool
    {
        foreach ([$result['general'], ...array_values($result['destinations'])] as $issues) {
            foreach ($issues as $issue) {
                if ($issue['severity'] === 'error') {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<array{code: string, severity: string, message: string}> */
    private function forAccount(?SocialAccount $account, ContentItem $item, string $text, int $mediaCount): array
    {
        if ($account === null || $account->status !== 'active') {
            return [self::issue('destination.disconnected', 'This account is no longer connected.')];
        }
        if ($account->brand_id !== $item->brand_id) {
            return [self::issue('destination.wrong_brand', 'This account isn\'t assigned to this post\'s brand.')];
        }
        if ($account->connection->status !== SocialConnection::ACTIVE) {
            return [self::issue('destination.needs_reauthorization', 'Reconnect this account before publishing.')];
        }

        $issues = [];
        $capabilityKey = $mediaCount === 0 ? 'content.publish.text' : ($mediaCount === 1 ? 'content.publish.image' : 'content.publish.carousel');
        $capability = $account->capabilities->firstWhere('capability_key', $capabilityKey);
        if ($capability === null || $capability->status !== 'available') {
            $issues[] = self::issue('destination.capability', $capability->reason ?? 'This account can\'t publish this kind of post.');
        }

        try {
            $connector = $this->registry->get($account->provider_key);
        } catch (Throwable) {
            return [...$issues, self::issue('destination.provider_unavailable', 'This network can\'t be published to right now.')];
        }
        if (! $connector instanceof PublishingConnector) {
            return [...$issues, self::issue('destination.provider_unavailable', 'Publishing isn\'t supported for this network yet.')];
        }
        $limits = $connector->publishingLimits();
        if (trim($text) === '' && $mediaCount === 0) {
            $issues[] = self::issue('content.empty', 'Add text or an image.');
        }
        if (mb_strlen($text) > $limits['max_text_length']) {
            $issues[] = self::issue('content.too_long', "Text is too long for {$connector->name()} (limit {$limits['max_text_length']} characters).");
        }
        if ($mediaCount > $limits['max_media']) {
            $issues[] = self::issue('content.too_many_media', "{$connector->name()} allows up to {$limits['max_media']} images per post.");
        }

        return $issues;
    }

    /** @return array{code: string, severity: string, message: string} */
    private static function issue(string $code, string $message, string $severity = 'error'): array
    {
        return ['code' => $code, 'severity' => $severity, 'message' => $message];
    }
}
