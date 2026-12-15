<?php

declare(strict_types=1);

namespace App\Modules\Agency\Application;

use App\Modules\Agency\Domain\WhiteLabelSetting;
use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Application\Entitlements;
use App\Modules\Media\Application\MediaStorage;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Str;

/**
 * White-label branding (BILLING.md §8): a name, logo, accent colour and support address shown to the
 * agency's clients, and a custom domain proven by a DNS TXT record. Serving the app on that domain
 * is a deployment step; here we only verify ownership.
 */
final class WhiteLabelService
{
    public const TXT_PREFIX = '_autocanvas-verify';

    public function __construct(
        private readonly Entitlements $entitlements,
        private readonly TxtResolver $dns,
        private readonly AuditLog $audit,
    ) {}

    public function settings(Workspace $workspace): WhiteLabelSetting
    {
        return WhiteLabelSetting::query()->firstOrNew(['workspace_id' => $workspace->id]);
    }

    /** @param array{brand_name?: string|null, logo_asset_id?: string|null, accent_color?: string|null, support_email?: string|null} $data */
    public function update(WorkspaceContext $ctx, array $data): WhiteLabelSetting
    {
        $this->entitlements->ensure($ctx->workspace, 'white_label');
        $settings = $this->settings($ctx->workspace);
        if (array_key_exists('logo_asset_id', $data) && $data['logo_asset_id'] !== null) {
            $logo = MediaAsset::query()->where('workspace_id', $ctx->workspace->id)->whereKey($data['logo_asset_id'])->first();
            if (! $logo || $logo->status !== MediaAsset::READY || ! str_starts_with((string) $logo->mime_type, 'image/')) {
                throw new ApiException('white_label.invalid_logo', 'Choose a ready image from this workspace\'s media library.', 422, ['fields' => ['logo_asset_id' => ['Choose a ready image.']]]);
            }
        }
        if (array_key_exists('accent_color', $data) && $data['accent_color'] !== null) {
            $ratio = self::contrastWithWhite($data['accent_color']);
            if ($ratio < 4.5) {
                throw new ApiException('white_label.low_contrast', sprintf('White text on this colour has a contrast of %.1f:1; it needs at least 4.5:1 to be readable. Choose a darker colour.', $ratio), 422, [
                    'fields' => ['accent_color' => ['Choose a darker colour (contrast with white text must be at least 4.5:1).']],
                ]);
            }
            $data['accent_color'] = strtolower($data['accent_color']);
        }
        $settings->forceFill(array_intersect_key($data, array_flip(['brand_name', 'logo_asset_id', 'accent_color', 'support_email'])))->save();
        $this->audit->record('white_label.updated', $ctx->workspace, $settings, ['fields' => array_keys($data)], $ctx->user);

        return $settings;
    }

    public function setDomain(WorkspaceContext $ctx, string $input): WhiteLabelSetting
    {
        $this->entitlements->ensure($ctx->workspace, 'white_label');
        $domain = self::normalizeDomain($input);
        $ownHost = parse_url((string) config('app.web_url'), PHP_URL_HOST);
        if ($domain === null || (is_string($ownHost) && ($domain === $ownHost || str_ends_with($domain, ".{$ownHost}")))) {
            throw new ApiException('white_label.invalid_domain', 'Enter a domain you own, like app.youragency.com.', 422, ['fields' => ['domain' => ['Enter a domain such as app.youragency.com.']]]);
        }
        $this->ensureUnclaimed($ctx->workspace, $domain);
        $settings = $this->settings($ctx->workspace);
        $settings->forceFill([
            'domain' => $domain, 'domain_status' => 'pending', 'domain_token' => Str::lower(Str::random(32)),
            'domain_error' => null, 'domain_checked_at' => null, 'domain_verified_at' => null,
        ])->save();
        $this->audit->record('white_label.domain_added', $ctx->workspace, $settings, ['domain' => $domain], $ctx->user);

        return $settings;
    }

    public function verifyDomain(WorkspaceContext $ctx): WhiteLabelSetting
    {
        $this->entitlements->ensure($ctx->workspace, 'white_label');
        $settings = $this->settings($ctx->workspace);
        if (! $settings->exists || $settings->domain === null) {
            throw new ApiException('white_label.no_domain', 'Add a domain first.', 409);
        }
        $this->ensureUnclaimed($ctx->workspace, $settings->domain);
        $expected = "autocanvas-verify={$settings->domain_token}";
        $found = in_array($expected, array_map('trim', $this->dns->txt(self::TXT_PREFIX.'.'.$settings->domain)), true);
        $settings->forceFill($found
            ? ['domain_status' => 'verified', 'domain_verified_at' => now(), 'domain_error' => null, 'domain_checked_at' => now()]
            : ['domain_status' => 'failed', 'domain_error' => 'We couldn\'t find the TXT record yet. DNS changes can take up to 48 hours to appear.', 'domain_checked_at' => now()]
        )->save();
        $this->audit->record($found ? 'white_label.domain_verified' : 'white_label.domain_check_failed', $ctx->workspace, $settings, ['domain' => $settings->domain], $ctx->user);

        return $settings;
    }

    public function removeDomain(WorkspaceContext $ctx): WhiteLabelSetting
    {
        $settings = $this->settings($ctx->workspace);
        if ($settings->exists && $settings->domain !== null) {
            $domain = $settings->domain;
            $settings->forceFill(['domain' => null, 'domain_status' => 'none', 'domain_token' => null, 'domain_error' => null, 'domain_checked_at' => null, 'domain_verified_at' => null])->save();
            $this->audit->record('white_label.domain_removed', $ctx->workspace, $settings, ['domain' => $domain], $ctx->user);
        }

        return $settings;
    }

    /**
     * The branding a workspace shows: its own, when its plan includes white-label, otherwise its
     * agency's for a client workspace.
     *
     * @return array{name: string, logo_url: string|null, accent_color: string|null, support_email: string|null, domain: string|null, source: string}|null
     */
    public function brandingFor(Workspace $workspace): ?array
    {
        foreach ([[$workspace, 'self'], [$workspace->parent, 'agency']] as [$candidate, $source]) {
            if (! $candidate instanceof Workspace || ! $this->entitlements->allows($candidate, 'white_label')) {
                continue;
            }
            $s = WhiteLabelSetting::query()->with('logo.renditions')->where('workspace_id', $candidate->id)->first();
            if ($s === null || ($s->brand_name === null && $s->logo_asset_id === null && $s->accent_color === null)) {
                continue;
            }
            $logo = null;
            if ($s->logo && $s->logo->status === MediaAsset::READY) {
                $thumb = $s->logo->thumbnail();
                $logo = app(MediaStorage::class)->temporaryUrl(($thumb ?? $s->logo)->storage_key, now()->addMinutes((int) config('media.download_url_ttl_minutes')));
            }

            return [
                'name' => $s->brand_name ?? $candidate->name, 'logo_url' => $logo, 'accent_color' => $s->accent_color,
                'support_email' => $s->support_email, 'domain' => $s->domain_status === 'verified' ? $s->domain : null, 'source' => $source,
            ];
        }

        return null;
    }

    public static function contrastWithWhite(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return 1.05 / ($luminance + 0.05);
    }

    public static function normalizeDomain(string $input): ?string
    {
        $domain = strtolower(trim($input));
        $domain = (string) preg_replace('#^https?://#', '', $domain);
        $domain = rtrim(explode('/', $domain)[0], '.');

        return preg_match('/^(?=.{4,191}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain) === 1 ? $domain : null;
    }

    private function ensureUnclaimed(Workspace $workspace, string $domain): void
    {
        $taken = WhiteLabelSetting::query()->where('domain', $domain)->where('domain_status', 'verified')->where('workspace_id', '!=', $workspace->id)->exists();
        if ($taken) {
            throw new ApiException('white_label.domain_taken', 'Another workspace has already verified this domain.', 409, ['fields' => ['domain' => ['This domain is already in use.']]]);
        }
    }
}
