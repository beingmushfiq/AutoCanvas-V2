<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Application;

use App\Modules\Identity\Domain\User;
use App\Modules\PlatformAdmin\Domain\PlatformControl;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Registry and cache-backed runtime store for platform kill switches and feature overrides.
 * Used by RequireFeature and Track 3 Advertising mutation guards.
 */
final class PlatformControls
{
    public const CACHE_KEY = 'platform:controls:map';

    /** @var array<string, array{category: string, default: bool, description: string}> */
    public const DEFINITIONS = [
        // Advertising emergency kill switches (reused directly by Track 3).
        'ads.read_only' => ['category' => 'advertising', 'default' => false, 'description' => 'Switch all advertising operations into read-only mode (reporting continues).'],
        'ads.pause_mutations' => ['category' => 'advertising', 'default' => false, 'description' => 'Pause all mutating advertising API requests globally.'],
        'ads.pause_new_campaigns' => ['category' => 'advertising', 'default' => false, 'description' => 'Pause new campaign creation across all workspaces.'],
        'ads.pause_launches' => ['category' => 'advertising', 'default' => false, 'description' => 'Pause campaign launches and activations globally.'],
        'ads.pause_budget_increases' => ['category' => 'advertising', 'default' => false, 'description' => 'Pause all advertising budget increases globally.'],
        'ads.pause_automation' => ['category' => 'advertising', 'default' => false, 'description' => 'Pause all automated advertising rules and AI optimization executions.'],
        'ads.pause_sync' => ['category' => 'advertising', 'default' => false, 'description' => 'Pause background advertising synchronization jobs.'],

        // Runtime platform emergency switches.
        'platform.pause_publishing' => ['category' => 'emergency', 'default' => false, 'description' => 'Pause outbound social publishing dispatches globally.'],
        'platform.pause_ai_generations' => ['category' => 'emergency', 'default' => false, 'description' => 'Pause new AI text and image generation jobs globally.'],

        // Runtime feature flag overrides (defaults come from config/features.php).
        'feature.ugc' => ['category' => 'feature', 'default' => true, 'description' => 'Enable UGC Studio module across workspaces.'],
        'feature.whatsapp' => ['category' => 'feature', 'default' => true, 'description' => 'Enable WhatsApp Business module across workspaces.'],
        'feature.website' => ['category' => 'feature', 'default' => true, 'description' => 'Enable Website Studio module across workspaces.'],
        'feature.gbp' => ['category' => 'feature', 'default' => true, 'description' => 'Enable Local Presence & Reviews module (remains policy-gated).'],
        'feature.growth' => ['category' => 'feature', 'default' => true, 'description' => 'Enable Growth Hub cross-service orchestration.'],
        'feature.crm' => ['category' => 'feature', 'default' => true, 'description' => 'Enable canonical AI-native CRM module.'],
        'feature.advertising' => ['category' => 'feature', 'default' => true, 'description' => 'Enable Advertising Management Suite across workspaces.'],
    ];

    public static function defaultFor(string $key): bool
    {
        if (str_starts_with($key, 'feature.')) {
            return (bool) config('features.'.substr($key, 8), false);
        }

        return self::DEFINITIONS[$key]['default'] ?? false;
    }

    /** Check whether a kill switch is currently active. Fails safe to false on schema absence during bootstrap. */
    public static function isEnabled(string $key): bool
    {
        $map = self::cachedMap();
        if (array_key_exists($key, $map)) {
            return $map[$key];
        }

        return self::defaultFor($key);
    }

    /** Override lookup for RequireFeature; returns null when no DB override is stored. */
    public static function featureOverride(string $feature): ?bool
    {
        $key = "feature.{$feature}";
        $map = self::cachedMap();

        return array_key_exists($key, $map) ? $map[$key] : null;
    }

    /** @return list<array{key: string, category: string, value: bool, default_value: bool, description: string, reason: string|null, updated_by: string|null, updated_at: string|null}> */
    public function list(): array
    {
        $stored = PlatformControl::query()->get()->keyBy('key');
        $userNames = User::query()->whereIn('id', $stored->pluck('updated_by')->filter()->unique()->all())->pluck('name', 'id');

        $out = [];
        foreach (self::DEFINITIONS as $key => $meta) {
            /** @var PlatformControl|null $row */
            $row = $stored->get($key);
            $default = self::defaultFor($key);
            $out[] = [
                'key' => $key,
                'category' => $meta['category'],
                'value' => $row !== null ? $row->value : $default,
                'default_value' => $default,
                'description' => $meta['description'],
                'reason' => $row?->reason,
                'updated_by' => $row?->updated_by !== null ? ($userNames[$row->updated_by] ?? null) : null,
                'updated_at' => $row?->updated_at?->toIso8601String(),
            ];
        }

        return $out;
    }

    /** @return array{key: string, category: string, value: bool, default_value: bool, description: string, reason: string|null, updated_by: string|null, updated_at: string|null} */
    public function set(string $key, bool $value, string $reason, User $operator): array
    {
        if (! array_key_exists($key, self::DEFINITIONS)) {
            throw new ApiException('not_found', 'Unknown control key.', 404);
        }
        $meta = self::DEFINITIONS[$key];
        $row = PlatformControl::query()->updateOrCreate(
            ['key' => $key],
            [
                'category' => $meta['category'],
                'value' => $value,
                'description' => $meta['description'],
                'reason' => trim($reason),
                'updated_by' => $operator->id,
            ],
        );
        self::flushCache();

        PlatformAudit::record($operator, 'platform.control_updated', 'PlatformControl', $key, $reason, ['value' => $value]);

        return [
            'key' => $row->key,
            'category' => $row->category,
            'value' => $row->value,
            'default_value' => self::defaultFor($key),
            'description' => $row->description,
            'reason' => $row->reason,
            'updated_by' => $operator->name,
            'updated_at' => $row->updated_at?->toIso8601String(),
        ];
    }

    public static function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, bool> */
    private static function cachedMap(): array
    {
        try {
            /** @var array<string, bool> $cached */
            $cached = Cache::remember(self::CACHE_KEY, 60, static function (): array {
                return PlatformControl::query()->pluck('value', 'key')->map(fn ($v): bool => (bool) $v)->all();
            });

            return $cached;
        } catch (Throwable) {
            return [];
        }
    }
}
