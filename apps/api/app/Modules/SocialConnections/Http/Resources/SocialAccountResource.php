<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Http\Resources;

use App\Modules\SocialConnections\Domain\AccountCapability;
use App\Modules\SocialConnections\Domain\SocialAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SocialAccount */
final class SocialAccountResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var SocialAccount $a */
        $a = $this->resource;
        $a->loadMissing('capabilities');

        return [
            'id' => $a->id,
            'connection_id' => $a->connection_id,
            'provider' => $a->provider_key,
            'account_type' => $a->account_type,
            'display_name' => $a->display_name,
            'username' => $a->username,
            'avatar_url' => $a->avatar_url,
            'brand_id' => $a->brand_id,
            'status' => $a->status,
            'capabilities' => $a->capabilities->sortBy('capability_key')->values()->map(fn (AccountCapability $c): array => [
                'key' => $c->capability_key,
                'status' => $c->expires_at !== null && $c->expires_at->isPast() ? 'unknown' : $c->status,
                'reason' => $c->reason,
                'required_scopes' => $c->required_scopes,
                'checked_at' => $c->checked_at->toIso8601String(),
            ])->all(),
        ];
    }
}
