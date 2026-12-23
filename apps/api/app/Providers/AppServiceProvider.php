<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Advertising\Application\AdvertisingProviderRegistry;
use App\Modules\Advertising\Providers\GoogleAdsAdapter;
use App\Modules\Advertising\Providers\LinkedInAdsAdapter;
use App\Modules\Advertising\Providers\MetaAdsAdapter;
use App\Modules\Advertising\Providers\TikTokAdsAdapter;
use App\Modules\Agency\Application\DnsTxtResolver;
use App\Modules\Agency\Application\TxtResolver;
use App\Modules\Ai\Application\ImageProviderCatalog;
use App\Modules\Ai\Application\ProviderCatalog;
use App\Modules\Ai\Providers\AnthropicProvider;
use App\Modules\Ai\Providers\GeminiProvider;
use App\Modules\Ai\Providers\OpenAiImageProvider;
use App\Modules\Ai\Providers\OpenAiProvider;
use App\Modules\Ai\Providers\SimulatedImageProvider;
use App\Modules\Ai\Providers\SimulatedProvider;
use App\Modules\Audit\Listeners\RecordAuthenticationEvents;
use App\Modules\Crm\Application\LocalCrmAdapter;
use App\Modules\Crm\Contracts\CrmSyncPort;
use App\Modules\Demo\Application\SimulationPolicy;
use App\Modules\Demo\Console\PruneDemoSandboxes;
use App\Modules\Feed\Fetching\DnsHostResolver;
use App\Modules\Feed\Fetching\HostResolver;
use App\Modules\Media\Application\DiskMediaStorage;
use App\Modules\Media\Application\LocalSignedMediaStorage;
use App\Modules\Media\Application\MediaStorage;
use App\Modules\SocialConnections\Application\LocalSecretVault;
use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\SocialConnections\Connectors\ConnectorRegistry;
use App\Modules\SocialConnections\Connectors\TestNetworkConnector;
use App\Modules\Tenancy\Application\PermissionCatalog;
use App\Modules\Tenancy\Domain\Workspace;
use App\Shared\Console\SetUpLocalStorage;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(HostResolver::class, DnsHostResolver::class);
        $this->app->bind(CrmSyncPort::class, LocalCrmAdapter::class);
        $this->app->bind(\App\Modules\Website\Hosting\TxtResolver::class, \App\Modules\Website\Hosting\DnsTxtResolver::class);
        $this->app->bind(TxtResolver::class, DnsTxtResolver::class);
        $this->app->singleton(ProviderCatalog::class, fn ($app) => new ProviderCatalog([
            'simulated' => new SimulatedProvider,
            'anthropic' => new AnthropicProvider,
            'openai' => new OpenAiProvider,
            'gemini' => new GeminiProvider,
        ], $app->make(SecretVault::class)));
        $this->app->singleton(ImageProviderCatalog::class, fn ($app) => new ImageProviderCatalog([
            'simulated' => new SimulatedImageProvider,
            'openai' => new OpenAiImageProvider,
        ], $app->make(SecretVault::class)));
        $this->app->singleton(MediaStorage::class, function (): MediaStorage {
            $disk = (string) config('media.disk');
            $driver = (string) config("filesystems.disks.{$disk}.driver");

            return $driver === 'local'
                ? new LocalSignedMediaStorage($disk)
                : new DiskMediaStorage($disk);
        });
        $this->app->singleton(AdvertisingProviderRegistry::class, function (): AdvertisingProviderRegistry {
            $registry = new AdvertisingProviderRegistry;
            $registry->registerAdapter(new MetaAdsAdapter);
            $registry->registerAdapter(new GoogleAdsAdapter);
            $registry->registerAdapter(new TikTokAdsAdapter);
            $registry->registerAdapter(new LinkedInAdsAdapter);

            return $registry;
        });

        $this->app->singleton(SecretVault::class, fn () => new LocalSecretVault(
            config('secrets.local_key'),
            (string) config('secrets.local_key_version'),
            (string) config('app.key'),
            $this->app->isProduction(),
        ));

        $this->app->singleton(ConnectorRegistry::class, function (): ConnectorRegistry {
            $registry = new ConnectorRegistry;
            // Outside production as before; in production only for live demo sandboxes (D-235), which
            // SimulationPolicy keeps away from every real workspace.
            if (SimulationPolicy::registersTestNetwork()) {
                $registry->register(new TestNetworkConnector((string) config('app.web_url')));
            }

            return $registry;
        });
    }

    public function boot(): void
    {
        Event::subscribe(RecordAuthenticationEvents::class);

        // Bind {workspace} for every route, even when the controller does not type-hint it:
        // ResolveWorkspace needs the model to check membership.
        Route::model('workspace', Workspace::class);
        $this->configureRateLimits();

        Artisan::command('autocanvas:sync-permissions', function (): void {
            PermissionCatalog::sync();
            $this->info('Permissions and system roles synced.');
        })->purpose('Sync the permission registry and system roles');

        if ($this->app->runningInConsole()) {
            $this->commands([SetUpLocalStorage::class, PruneDemoSandboxes::class]);
        }
    }

    /** docs/SECURITY.md §2/§5: progressive limits on sensitive endpoints. */
    private function configureRateLimits(): void
    {
        $byUserOrIp = fn (Request $request): string => (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($byUserOrIp($request)));
        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by((string) $request->ip()));
        RateLimiter::for('verification', fn (Request $request) => Limit::perMinute(6)->by($byUserOrIp($request)));
        RateLimiter::for('invitation-lookup', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));
        RateLimiter::for('oauth-start', fn (Request $request) => Limit::perMinute(10)->by($byUserOrIp($request)));
        RateLimiter::for('oauth-callback', fn (Request $request) => Limit::perMinute(20)->by($byUserOrIp($request)));
        RateLimiter::for('media-uploads', fn (Request $request) => Limit::perMinute(60)->by($byUserOrIp($request)));
        RateLimiter::for('feed-sources', fn (Request $request) => Limit::perMinute(10)->by($byUserOrIp($request)));
        RateLimiter::for('ai-generations', fn (Request $request) => Limit::perMinute(20)->by($byUserOrIp($request)));
        RateLimiter::for('ai-keys', fn (Request $request) => Limit::perMinute(10)->by($byUserOrIp($request)));
        RateLimiter::for('inbox-replies', fn (Request $request) => Limit::perMinute(30)->by($byUserOrIp($request)));
        RateLimiter::for('analytics-export', fn (Request $request) => Limit::perMinute(5)->by($byUserOrIp($request)));
        RateLimiter::for('invitations', fn (Request $request) => Limit::perHour(30)->by($byUserOrIp($request)));
    }
}
