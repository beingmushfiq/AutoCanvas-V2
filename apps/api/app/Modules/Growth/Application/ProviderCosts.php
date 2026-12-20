<?php

declare(strict_types=1);

namespace App\Modules\Growth\Application;

use App\Modules\Growth\Domain\ProviderCost;
use App\Modules\Website\Domain\WebsiteRelease;
use App\Modules\WhatsApp\Domain\WaAccount;
use App\Modules\WhatsApp\Domain\WaConversation;
use App\Modules\WhatsApp\Domain\WaMessage;
use App\Modules\WhatsApp\Domain\WaNumber;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The record-only provider-cost ledger (E18-05, D-168): estimated costs from placeholder rate cards,
 * written once per source so retries and repeated webhooks never count twice. Nothing is charged.
 */
final class ProviderCosts
{
    /** A business-initiated WhatsApp message was delivered: Meta charges per delivered template message. */
    public static function whatsappDelivered(WaMessage $message): void
    {
        if ($message->direction !== 'out' || $message->category === null || $message->category === 'service') {
            return;
        }
        $conversation = WaConversation::query()->find($message->conversation_id);
        $number = $conversation ? WaNumber::query()->find($conversation->phone_number_id) : null;
        $account = $number ? WaAccount::query()->find($number->account_id) : null;
        $simulated = $account === null || $account->provider === 'simulated';
        self::record($message->workspace_id, 'whatsapp', $account->provider ?? 'simulated', "{$message->category} message", 1,
            $simulated ? 0 : (int) config("growth.costs.whatsapp.{$message->category}", 0), $simulated, 'whatsapp_message', $message->id);
    }

    /** Record estimated provider cost of a completed AI text generation (BYOK or managed). */
    public static function aiTextCompleted(string $workspaceId, string $jobId, string $providerKey, int $costMicros, bool $simulated): void
    {
        $unit = $simulated ? 0 : ($costMicros > 0 ? $costMicros : (int) config('growth.costs.ai.text_generation', 0));
        self::record($workspaceId, 'ai', $providerKey, 'text generation', 1, $unit, $simulated, 'ai_generation', $jobId);
    }

    /** Record estimated provider cost of a completed AI image generation. */
    public static function aiImageCompleted(string $workspaceId, string $jobId, string $providerKey, bool $simulated): void
    {
        $unit = $simulated ? 0 : (int) config('growth.costs.ai.image_generation', 0);
        self::record($workspaceId, 'ai', $providerKey, 'image generation', 1, $unit, $simulated, 'ai_image', $jobId);
    }

    /** Record estimated hosting deploy cost for a live website release. */
    public static function websiteReleaseDeployed(WebsiteRelease $release): void
    {
        $simulated = $release->provider === 'simulated';
        $unit = $simulated ? 0 : (int) config('growth.costs.website.release_deploy', 0);
        self::record($release->workspace_id, 'website', $release->provider, 'release deploy', 1, $unit, $simulated, 'website_release', $release->id);
    }

    public static function record(string $workspaceId, string $service, string $provider, string $item, int $quantity, int $unitMicros, bool $simulated, string $sourceType, string $sourceId): void
    {
        try {
            ProviderCost::query()->firstOrCreate(['source_type' => $sourceType, 'source_id' => $sourceId, 'item' => $item], [
                'workspace_id' => $workspaceId, 'service' => $service, 'provider' => $provider, 'quantity' => $quantity, 'unit_cost_micros' => $unitMicros,
                'currency' => (string) config('growth.costs.currency'), 'estimated' => true, 'simulated' => $simulated, 'occurred_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Recorded concurrently by another worker: once is enough.
        }
    }
}
