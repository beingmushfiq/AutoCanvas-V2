<?php

declare(strict_types=1);

namespace App\Modules\SocialConnections\Http\Controllers;

use App\Modules\Identity\Domain\User;
use App\Modules\SocialConnections\Application\AuthorizationFailed;
use App\Modules\SocialConnections\Application\ConnectionAuthorizer;
use App\Shared\Http\Errors\ApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Browser-facing OAuth redirect target. Always answers with a redirect to the web app and a
 * stable outcome code; provider responses and tokens are never shown or logged.
 */
final class OAuthCallbackController
{
    public function __invoke(Request $request, string $provider, ConnectionAuthorizer $authorizer): RedirectResponse
    {
        $web = rtrim((string) config('app.web_url'), '/');
        $user = $request->user();
        if (! $user instanceof User) {
            return redirect()->away($web.'/sign-in?next='.urlencode('/settings?tab=connections'));
        }

        try {
            $connection = $authorizer->complete($user, $provider, [
                'state' => $request->query('state') === null ? null : (string) $request->query('state'),
                'code' => $request->query('code') === null ? null : (string) $request->query('code'),
                'error' => $request->query('error') === null ? null : (string) $request->query('error'),
            ]);

            return redirect()->away($web.'/settings?'.http_build_query(['tab' => 'connections', 'connected' => $provider, 'workspace' => $connection->workspace_id]));
        } catch (AuthorizationFailed $e) {
            $reason = $e->reason;
            $workspace = $e->workspaceId;
        } catch (ApiException $e) {
            $reason = $e->errorCode === 'connection.provider_unavailable' ? 'provider_unavailable' : 'failed';
            $workspace = null;
        } catch (Throwable $e) {
            Log::error('OAuth callback failed', ['provider' => $provider, 'exception' => $e::class]);
            $reason = 'failed';
            $workspace = null;
        }

        return redirect()->away($web.'/settings?'.http_build_query(array_filter(['tab' => 'connections', 'connection_error' => $reason, 'workspace' => $workspace])));
    }
}
