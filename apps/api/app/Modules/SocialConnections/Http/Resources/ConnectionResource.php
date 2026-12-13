<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Http\Resources;

use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Domain\SocialConnection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Connection metadata only. Credentials are never loaded here. @mixin SocialConnection */
final class ConnectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var SocialConnection $c */
        $c = $this->resource;
        $c->loadMissing(['accounts.capabilities', 'connector']);
        $catalog = collect(app(ConnectorRegistry::class)->catalog())->keyBy('key');

        return [
            'id' => $c->id,
            'provider' => $c->provider_key,
            'provider_name' => $catalog[$c->provider_key]['name'] ?? $c->provider_key,
            'is_test' => (bool) ($catalog[$c->provider_key]['is_test'] ?? false),
            'display_name' => $c->display_name,
            'status' => $c->status,
            'scopes' => $c->scopes,
            'connected_by' => $c->connector?->name,
            'connected_at' => $c->created_at->toIso8601String(),
            'token_expires_at' => $c->token_expires_at?->toIso8601String(),
            'last_validated_at' => $c->last_validated_at?->toIso8601String(),
            'last_error' => $c->last_error,
            'accounts' => SocialAccountResource::collection($c->accounts->where('status', 'active')->values())->resolve($request),
        ];
    }
}
