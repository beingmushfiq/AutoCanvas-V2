<?php

declare(strict_types=1);

namespace App\Modules\Ai\Application;

use App\Modules\Ai\Domain\AiProviderKey;
use App\Modules\Ai\Providers\ProviderError;
use App\Modules\Audit\Application\AuditLog;
use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Shared\Http\Errors\ApiException;

/** Bring-your-own-key: save (test immediately), rotate, test, delete. Keys never leave encrypted storage. */
final class ProviderKeyService
{
    public function __construct(
        private readonly ProviderCatalog $catalog,
        private readonly SecretVault $vault,
        private readonly AuditLog $audit,
    ) {}

    public function save(WorkspaceContext $ctx, string $provider, string $plainKey): AiProviderKey
    {
        if ($this->catalog->isSimulated($provider) || ! in_array($provider, $this->catalog->keys(), true)) {
            throw new ApiException('ai.unknown_provider', 'This provider doesn\'t take your own key.', 422);
        }
        $plainKey = trim($plainKey);
        $existing = $this->catalog->workspaceKey($ctx->workspace, $provider);
        $key = $existing ?? new AiProviderKey(['workspace_id' => $ctx->workspace->id, 'provider_key' => $provider, 'created_by' => $ctx->user->id]);
        $key->forceFill([
            'encrypted_key' => $this->vault->encrypt($plainKey),
            'key_version' => $this->vault->keyVersion(),
            'key_hint' => '…'.mb_substr($plainKey, -4),
            'status' => 'untested',
            'last_error' => null,
        ])->save();
        $this->audit->record($existing ? 'ai.key_rotated' : 'ai.key_added', $ctx->workspace, $key, ['provider' => $provider]);

        return $this->test($key);
    }

    public function test(AiProviderKey $key): AiProviderKey
    {
        try {
            $this->catalog->provider($key->provider_key)->testKey($this->vault->decrypt($key->encrypted_key));
            $key->forceFill(['status' => 'valid', 'last_error' => null]);
        } catch (ProviderError $e) {
            // Only a rejected key is marked invalid; an outage leaves the status alone.
            $key->forceFill(['status' => $e->errorCode === ProviderError::AUTH ? 'invalid' : $key->status, 'last_error' => $e->getMessage()]);
        }
        $key->forceFill(['last_tested_at' => now()])->save();

        return $key;
    }

    public function delete(WorkspaceContext $ctx, AiProviderKey $key): void
    {
        $this->audit->record('ai.key_deleted', $ctx->workspace, $key, ['provider' => $key->provider_key]);
        $key->delete();
    }
}
