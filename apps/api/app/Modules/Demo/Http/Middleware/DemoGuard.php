<?php

declare(strict_types=1);

namespace App\Modules\Demo\Http\Middleware;

use App\Modules\Demo\Domain\DemoSandbox;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Http\Errors\ApiException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a live demo sandbox (D-235) away from anything real: money, other people, real providers,
 * real domains and hosting, and the throwaway account's own credentials. Everything else works, so
 * the visitor can try the product end to end on simulated data.
 */
final class DemoGuard
{
    /** Workspace routes a demo workspace may not use. */
    private const WORKSPACE_BLOCKED = [
        'billing.checkout', 'billing.credits.checkout', 'billing.portal',
        'billing.subscription.cancel', 'billing.subscription.change', 'billing.subscription.renew', 'billing.subscription.resume',
        'billing.simulated.complete', 'billing.simulated.renew',
        'invitations.store', 'members.update', 'members.destroy',
        'agency.clients.store', 'agency.clients.update', 'agency.clients.release',
        'ai.keys.save', 'ai.keys.delete', 'ai.keys.test',
        'advertising.accounts.connect', 'advertising.accounts.sync',
        'websites.domains.store', 'websites.domains.token', 'websites.domains.verify', 'websites.hosting',
        'whatsapp.numbers.store', 'whatsapp.campaigns.launch', 'whatsapp.campaigns.test',
    ];

    /** Account routes a demo visitor may not use. */
    private const USER_BLOCKED = [
        'me.update', 'user-password.update', 'password.confirm.store',
        'two-factor.enable', 'two-factor.confirm', 'two-factor.disable', 'two-factor.regenerate-recovery-codes',
        'workspaces.store',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $name = $request->route()?->getName();
        if ($name !== null && in_array($name, self::WORKSPACE_BLOCKED, true) && $this->workspace($request)?->isDemo() === true) {
            throw self::blocked();
        }
        if ($name !== null && in_array($name, self::USER_BLOCKED, true) && $request->user() !== null
            && DemoSandbox::query()->where('user_id', $request->user()->getAuthIdentifier())->exists()) {
            throw self::blocked();
        }

        return $next($request);
    }

    private function workspace(Request $request): ?Workspace
    {
        $param = $request->route('workspace');

        return $param instanceof Workspace ? $param : (is_string($param) ? Workspace::query()->find($param) : null);
    }

    private static function blocked(): ApiException
    {
        return new ApiException('demo.not_available', 'This isn\'t available in the demo. Create a free account to use it.', 403);
    }
}
