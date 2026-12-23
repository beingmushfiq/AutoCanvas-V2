<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Http\Controllers;

use App\Modules\Audit\Application\AuditLog;
use App\Modules\Brands\Domain\Brand;
use App\Modules\SocialConnections\Application\AccountSync;
use App\Modules\SocialConnections\Application\ConnectionAuthorizer;
use App\Modules\SocialConnections\Application\CredentialManager;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\SocialConnections\Http\Resources\ConnectionResource;
use App\Modules\SocialConnections\Http\Resources\SocialAccountResource;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class ConnectionController
{
    public function providers(ConnectorRegistry $registry, WorkspaceContext $ctx): JsonResponse
    {
        return new JsonResponse(['data' => $registry->catalog($ctx->workspace)]);
    }

    public function authorize(Request $request, WorkspaceContext $ctx, Workspace $workspace, string $provider, ConnectionAuthorizer $authorizer): JsonResponse
    {
        $brandId = $request->validate(['brand_id' => ['sometimes', 'nullable', 'uuid']])['brand_id'] ?? null;

        return new JsonResponse($authorizer->start($ctx, $provider, is_string($brandId) ? $brandId : null));
    }

    public function index(WorkspaceContext $ctx): AnonymousResourceCollection
    {
        return ConnectionResource::collection(
            $ctx->workspace->connections()->where('status', '!=', SocialConnection::REVOKED)->latest()->get(),
        );
    }

    public function refresh(WorkspaceContext $ctx, Workspace $workspace, SocialConnection $connection, CredentialManager $credentials, AccountSync $sync, ConnectorRegistry $registry): ConnectionResource
    {
        $token = $credentials->accessToken($connection); // 409 when reauthorization is needed
        $sync->sync($connection, $registry->get($connection->provider_key), $token);

        return new ConnectionResource($connection->fresh() ?? $connection);
    }

    public function destroy(WorkspaceContext $ctx, Workspace $workspace, SocialConnection $connection, CredentialManager $credentials, AuditLog $audit): Response
    {
        $credentials->destroy($connection);
        $audit->record('connection.disconnected', $ctx->workspace, $connection, ['provider' => $connection->provider_key]);

        return response()->noContent();
    }

    public function accounts(Request $request, WorkspaceContext $ctx): AnonymousResourceCollection
    {
        $brandId = $request->validate(['brand_id' => ['sometimes', 'uuid']])['brand_id'] ?? null;

        return SocialAccountResource::collection(
            $ctx->workspace->socialAccounts()->where('status', 'active')
                ->when($brandId, fn ($q) => $q->where('brand_id', $brandId))
                ->orderBy('display_name')->get(),
        );
    }

    public function updateAccount(Request $request, WorkspaceContext $ctx, Workspace $workspace, SocialAccount $socialAccount, AuditLog $audit): SocialAccountResource
    {
        $brandId = $request->validate(['brand_id' => ['present', 'nullable', 'uuid']])['brand_id'];
        if ($brandId !== null && ! Brand::query()->where('workspace_id', $ctx->workspace->id)->whereKey($brandId)->exists()) {
            throw new ApiException('connection.unknown_brand', 'Choose a brand from this workspace.', 422, [
                'fields' => ['brand_id' => ['Choose a brand from this workspace.']],
            ]);
        }
        $socialAccount->forceFill(['brand_id' => $brandId])->save();
        $audit->record('social_account.brand_changed', $ctx->workspace, $socialAccount, ['brand_id' => $brandId]);

        return new SocialAccountResource($socialAccount);
    }
}
