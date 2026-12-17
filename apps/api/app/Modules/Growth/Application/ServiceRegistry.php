<?php

declare(strict_types=1);

namespace App\Modules\Growth\Application;

use App\Modules\Content\Domain\ContentItem;
use App\Modules\LocalPresence\Domain\GbpLocation;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Ugc\Domain\UgcCampaign;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\WhatsApp\Domain\WaCampaign;
use App\Modules\WhatsApp\Domain\WaNumber;
use Illuminate\Database\Eloquent\Model;

/**
 * What each growth service is, which feature flag and permissions guard it, and how to describe one
 * of its objects (D-164). Orchestration only reads through here, so it never shows more than the
 * owning module would to the same person.
 */
final class ServiceRegistry
{
    /** @var array<string, array{label: string, flag: string|null, permissions: list<string>, class: class-string<Model>, plannable: bool, channel: bool}> */
    public const SERVICES = [
        'social_account' => ['label' => 'Social account', 'flag' => null, 'permissions' => ['workspace.view'], 'class' => SocialAccount::class, 'plannable' => false, 'channel' => true],
        'content' => ['label' => 'Post', 'flag' => null, 'permissions' => ['workspace.view'], 'class' => ContentItem::class, 'plannable' => true, 'channel' => false],
        'ugc_campaign' => ['label' => 'UGC campaign', 'flag' => 'ugc', 'permissions' => ['ugc.manage'], 'class' => UgcCampaign::class, 'plannable' => true, 'channel' => true],
        'whatsapp_number' => ['label' => 'WhatsApp number', 'flag' => 'whatsapp', 'permissions' => ['inbox.moderate', 'whatsapp.manage'], 'class' => WaNumber::class, 'plannable' => false, 'channel' => true],
        'whatsapp_campaign' => ['label' => 'WhatsApp campaign', 'flag' => 'whatsapp', 'permissions' => ['whatsapp.manage'], 'class' => WaCampaign::class, 'plannable' => true, 'channel' => false],
        'website' => ['label' => 'Website', 'flag' => 'website', 'permissions' => ['website.edit', 'website.publish'], 'class' => WebsiteProject::class, 'plannable' => true, 'channel' => true],
        'gbp_location' => ['label' => 'Business location', 'flag' => 'gbp', 'permissions' => ['inbox.moderate', 'location.manage', 'review.reply'], 'class' => GbpLocation::class, 'plannable' => true, 'channel' => true],
    ];

    public static function enabled(string $service): bool
    {
        $flag = self::SERVICES[$service]['flag'] ?? null;

        return $flag === null || (bool) config("features.{$flag}");
    }

    /** Whether this person may see objects of the service right now. */
    public static function visible(WorkspaceContext $ctx, string $service): bool
    {
        if (! isset(self::SERVICES[$service]) || ! self::enabled($service)) {
            return false;
        }
        foreach (self::SERVICES[$service]['permissions'] as $permission) {
            if ($ctx->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public static function visibleServices(WorkspaceContext $ctx): array
    {
        return array_values(array_filter(array_keys(self::SERVICES), fn (string $s): bool => self::visible($ctx, $s)));
    }

    /** An object of the service in this workspace, or null. */
    public static function find(string $service, string $workspaceId, string $id): ?Model
    {
        $class = self::SERVICES[$service]['class'];

        return $class::query()->where('workspace_id', $workspaceId)->whereKey($id)->first();
    }

    /** @return array{id: string, service: string, title: string, status: string, brand_id: string|null, link: string|null} */
    public static function describe(string $service, Model $m): array
    {
        $d = match (true) {
            $m instanceof SocialAccount => [$m->display_name.($m->username ? " (@{$m->username})" : ''), $m->status, $m->brand_id, '/settings?tab=connections'],
            $m instanceof ContentItem => [$m->title, $m->status, $m->brand_id, "/content/{$m->id}"],
            $m instanceof UgcCampaign => [$m->name, $m->status, $m->brand_id, "/ugc-studio/campaigns/{$m->id}"],
            $m instanceof WaNumber => [$m->display_number, $m->status, $m->brand_id, '/whatsapp?tab=setup'],
            $m instanceof WaCampaign => [$m->name, $m->status, WaNumber::query()->whereKey($m->phone_number_id)->value('brand_id'), '/whatsapp?tab=campaigns'],
            $m instanceof WebsiteProject => [$m->name, $m->live_release_id !== null ? ($m->health_status === 'down' ? 'down' : 'live') : 'not_published', $m->brand_id, "/websites/{$m->id}"],
            $m instanceof GbpLocation => [$m->title, $m->verified ? ($m->managed ? 'managed' : 'verified') : 'unverified', $m->brand_id, '/local-presence'],
            default => ['', '', null, null],
        };

        return ['id' => (string) $m->getKey(), 'service' => $service, 'title' => (string) $d[0], 'status' => (string) $d[1], 'brand_id' => is_string($d[2]) ? $d[2] : null, 'link' => $d[3]];
    }
}
