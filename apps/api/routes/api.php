<?php

declare(strict_types=1);

use App\Modules\Advertising\Http\Controllers\AdvertisingAutomationController;
use App\Modules\Advertising\Http\Controllers\AdvertisingBuilderController;
use App\Modules\Advertising\Http\Controllers\AdvertisingCampaignController;
use App\Modules\Advertising\Http\Controllers\AdvertisingController;
use App\Modules\Advertising\Http\Controllers\AdvertisingGrowthController;
use App\Modules\Agency\Http\Controllers\AgencyController;
use App\Modules\Ai\Http\Controllers\AiController;
use App\Modules\Analytics\Http\Controllers\AnalyticsController;
use App\Modules\Audit\Http\Controllers\AuditEventController;
use App\Modules\Automation\Http\Controllers\AutomationController;
use App\Modules\Billing\Http\Controllers\BillingController;
use App\Modules\Brands\Http\Controllers\BrandController;
use App\Modules\Collaboration\Http\Controllers\CollaborationController;
use App\Modules\Collaboration\Http\Controllers\TaskController;
use App\Modules\Content\Http\Controllers\CalendarController;
use App\Modules\Content\Http\Controllers\ContentController;
use App\Modules\Crm\Http\Controllers\CrmController;
use App\Modules\Demo\Http\Controllers\DemoController;
use App\Modules\Feed\Http\Controllers\DiscoverController;
use App\Modules\Feed\Http\Controllers\FeedController;
use App\Modules\Feed\Http\Controllers\FeedSourceController;
use App\Modules\Growth\Http\Controllers\GrowthController;
use App\Modules\Identity\Http\Controllers\CurrentUserController;
use App\Modules\Identity\Http\Controllers\EmailVerificationController;
use App\Modules\Identity\Http\Controllers\NotificationController;
use App\Modules\Identity\Http\Controllers\RegisterController;
use App\Modules\Identity\Http\Controllers\SessionController;
use App\Modules\Inbox\Http\Controllers\InboxController;
use App\Modules\LocalPresence\Http\Controllers\LocalPresenceController;
use App\Modules\Media\Http\Controllers\LocalMediaSignedController;
use App\Modules\Media\Http\Controllers\MediaController;
use App\Modules\PlatformAdmin\Http\Controllers\PlatformAdminController;
use App\Modules\SocialConnections\Http\Controllers\ConnectionController;
use App\Modules\Tenancy\Http\Controllers\InvitationAcceptanceController;
use App\Modules\Tenancy\Http\Controllers\InvitationController;
use App\Modules\Tenancy\Http\Controllers\MemberController;
use App\Modules\Tenancy\Http\Controllers\RoleController;
use App\Modules\Tenancy\Http\Controllers\WorkspaceController;
use App\Modules\Ugc\Http\Controllers\UgcController;
use App\Modules\Website\Http\Controllers\WebsiteController;
use App\Modules\Website\Http\Controllers\WebsiteExtrasController;
use App\Modules\WhatsApp\Http\Controllers\WhatsAppController;
use App\Shared\Http\Controllers\HealthController;
use App\Shared\Http\Controllers\PrivacyController;
use App\Shared\Privacy\PersonalDataRegistry;
use Illuminate\Support\Facades\Route;

// Mounted at /api/v1 (see bootstrap/app.php). Keep in step with contracts/openapi.yaml.
// Sign-in, password and two-factor routes come from Fortify under /api/v1/auth (config/fortify.php).

Route::prefix('health')->group(function (): void {
    Route::get('live', [HealthController::class, 'live'])->name('health.live');
    Route::get('ready', [HealthController::class, 'ready'])->name('health.ready');
    // Operational gauges; bearer-token gated, throttled, and invisible (404) until a token is set.
    Route::get('metrics', [HealthController::class, 'metrics'])->middleware('throttle:60,1')->name('health.metrics');
});

// --- Public identity endpoints -------------------------------------------------------------
Route::prefix('auth')->group(function (): void {
    Route::post('register', RegisterController::class)->middleware('throttle:register')->name('auth.register');
    Route::post('email/verify/{user}/{hash}', [EmailVerificationController::class, 'verify'])
        ->whereUuid('user')->middleware('throttle:verification')->name('auth.verification.verify');
    Route::post('email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware(['auth:sanctum', 'throttle:verification'])->name('auth.verification.send');
});

Route::post('invitations/lookup', [InvitationAcceptanceController::class, 'lookup'])
    ->middleware('throttle:invitation-lookup')->name('invitations.lookup');

// Live demo (D-235): a bot check, then one click makes a fictional sandbox and signs the visitor in.
Route::get('demo/challenge', [DemoController::class, 'challenge'])->middleware('throttle:30,1')->name('demo.challenge');
Route::post('demo/sandboxes', [DemoController::class, 'store'])->middleware('throttle:10,1')->name('demo.sandboxes.store');

// Public plan catalogue for the landing page's pricing section: read-only, no workspace data.
Route::get('public/plans', [BillingController::class, 'publicPlans'])->middleware('throttle:60,1')->name('public.plans');

// Payment gateway webhooks & server-verified redirect callbacks: no session; every outcome is verified server-to-server.
Route::post('billing/webhooks/{gateway}', [BillingController::class, 'webhook'])->whereIn('gateway', ['stripe', 'bkash', 'nagad', 'simulated'])->middleware('throttle:120,1')->name('billing.webhooks');
Route::get('billing/callbacks/{gateway}', [BillingController::class, 'callback'])->whereIn('gateway', ['bkash', 'nagad'])->middleware('throttle:60,1')->name('billing.callbacks');

// Advertising OAuth callback: no session; validates single-use cache-backed state + PKCE code_verifier.
Route::get('advertising/oauth/{provider}/callback', [AdvertisingCampaignController::class, 'oauthCallback'])
    ->whereIn('provider', ['meta', 'google', 'tiktok', 'linkedin'])
    ->middleware(['feature:advertising', 'throttle:oauth-callback'])
    ->name('advertising.oauth.callback');

// Signed local private-disk media URLs (used when MEDIA_DISK=local on Laragon; staging/prod use S3).
Route::prefix('media/signed')->middleware('throttle:120,1')->group(function (): void {
    Route::options('upload', [LocalMediaSignedController::class, 'preflight']);
    Route::put('upload', [LocalMediaSignedController::class, 'upload'])->name('media.signed.upload');
    Route::get('download', [LocalMediaSignedController::class, 'download'])->name('media.signed.download');
});

// Automation webhooks: no session; verified by HMAC-SHA256 X-AutoCanvas-Signature.
Route::post('automation/webhooks/{workflow}', [AutomationController::class, 'webhook'])->whereUuid('workflow')->middleware('throttle:120,1')->name('automation.webhooks');

// WhatsApp webhooks: no session; verified by signature (and Meta's subscription check).
// Website Studio public endpoints: form posts from published sites, and the simulated host.
Route::middleware('feature:website')->group(function (): void {
    Route::post('website-forms/{form}/submissions', [WebsiteController::class, 'submitForm'])->whereUuid('form')->middleware('throttle:10,1')->name('website.forms.submit');
    Route::post('website-analytics/{slug}', [WebsiteExtrasController::class, 'ingestAnalytics'])->where('slug', '[a-z0-9-]{1,80}')->middleware('throttle:120,1')->name('website.analytics.ingest');
    Route::get('hosted/{slug}/{path?}', [WebsiteController::class, 'hosted'])->where('slug', '[a-z0-9-]{1,80}')->where('path', '.*')->middleware('throttle:600,1')->name('website.hosted');
});
Route::middleware(['feature:whatsapp', 'throttle:600,1'])->group(function (): void {
    Route::get('whatsapp/webhooks/{provider}', [WhatsAppController::class, 'verifyWebhook'])->whereIn('provider', ['meta', 'simulated'])->name('whatsapp.webhooks.verify');
    Route::post('whatsapp/webhooks/{provider}', [WhatsAppController::class, 'webhook'])->whereIn('provider', ['meta', 'simulated'])->name('whatsapp.webhooks');
});

// --- Authenticated --------------------------------------------------------------------------
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('me', [CurrentUserController::class, 'show'])->name('me.show');
    Route::patch('me', [CurrentUserController::class, 'update'])->name('me.update');

    // Isolated Platform Operator Master Control Panel: 404 for non-operators, 403 mfa.required without 2FA.
    Route::prefix('admin')->middleware('platform.operator')->group(function (): void {
        Route::get('health', [PlatformAdminController::class, 'health'])->name('admin.health');
        Route::get('controls', [PlatformAdminController::class, 'controls'])->name('admin.controls.index');
        Route::put('controls/{controlKey}', [PlatformAdminController::class, 'updateControl'])->where('controlKey', '[a-z0-9._-]{2,80}')->name('admin.controls.update');
        Route::get('tenants', [PlatformAdminController::class, 'tenants'])->name('admin.tenants.index');
        Route::post('tenants/{workspaceId}/support-access', [PlatformAdminController::class, 'grantSupportAccess'])->whereUuid('workspaceId')->name('admin.support-access.store');
        Route::delete('support-access/{grantId}', [PlatformAdminController::class, 'revokeSupportAccess'])->whereUuid('grantId')->name('admin.support-access.destroy');
        Route::get('providers', [PlatformAdminController::class, 'providers'])->name('admin.providers.index');
        Route::get('advertising/readiness', [AdvertisingAutomationController::class, 'adminReadiness'])->name('admin.advertising.readiness');
        Route::get('audit-logs', [PlatformAdminController::class, 'auditLogs'])->name('admin.audit-logs.index');
    });

    Route::get('me/sessions', [SessionController::class, 'index'])->name('me.sessions.index');
    Route::delete('me/sessions', [SessionController::class, 'destroyOthers'])->name('me.sessions.destroy-others');
    Route::delete('me/sessions/{session}', [SessionController::class, 'destroy'])->name('me.sessions.destroy');

    Route::get('me/notification-preferences', [CollaborationController::class, 'preferences'])->name('me.notification-preferences');
    Route::put('me/notification-preferences', [CollaborationController::class, 'updatePreferences'])->name('me.notification-preferences.update');
    Route::get('me/notifications', [NotificationController::class, 'index'])->name('me.notifications.index');
    Route::post('me/notifications/read-all', [NotificationController::class, 'readAll'])->name('me.notifications.read-all');
    Route::post('me/notifications/{notification}/read', [NotificationController::class, 'read'])
        ->whereUuid('notification')->name('me.notifications.read');

    Route::post('invitations/accept', [InvitationAcceptanceController::class, 'accept'])
        ->middleware(['verified.email', 'throttle:invitation-lookup'])->name('invitations.accept');

    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('workspaces', [WorkspaceController::class, 'store'])->middleware('verified.email')->name('workspaces.store');

    // Everything below acts inside one workspace. `workspace` resolves the caller's membership
    // (404 if none) and `permission:<key>` checks it. Child bindings are scoped to the workspace.
    Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware('workspace')->scopeBindings()
        ->group(function (): void {
            Route::get('/', [WorkspaceController::class, 'show'])->middleware('permission:workspace.view')->name('workspaces.show');
            Route::patch('/', [WorkspaceController::class, 'update'])->middleware('permission:workspace.manage')->name('workspaces.update');

            Route::get('members', [MemberController::class, 'index'])->middleware('permission:workspace.view')->name('members.index');
            Route::patch('members/{membership}', [MemberController::class, 'update'])
                ->whereUuid('membership')->middleware('permission:team.manage')->name('members.update');
            // Leaving is allowed without team.manage; the service enforces the rules.
            Route::delete('members/{membership}', [MemberController::class, 'destroy'])
                ->whereUuid('membership')->name('members.destroy');

            Route::get('invitations', [InvitationController::class, 'index'])->middleware('permission:team.manage')->name('invitations.index');
            Route::post('invitations', [InvitationController::class, 'store'])
                ->middleware(['permission:team.manage', 'verified.email', 'throttle:invitations'])->name('invitations.store');
            Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])
                ->whereUuid('invitation')->middleware('permission:team.manage')->name('invitations.destroy');

            Route::get('roles', [RoleController::class, 'index'])->middleware('permission:workspace.view')->name('roles.index');
            Route::post('roles', [RoleController::class, 'store'])->middleware('permission:team.manage')->name('roles.store');
            Route::patch('roles/{roleKey}', [RoleController::class, 'update'])->where('roleKey', '[a-z0-9_]{2,64}')->middleware('permission:team.manage')->name('roles.update');
            Route::delete('roles/{roleKey}', [RoleController::class, 'destroy'])->where('roleKey', '[a-z0-9_]{2,64}')->middleware('permission:team.manage')->name('roles.destroy');
            Route::get('tasks', [TaskController::class, 'index'])->middleware('permission:workspace.view')->name('tasks.index');
            Route::post('tasks', [TaskController::class, 'store'])->middleware('permission:workspace.view')->name('tasks.store');
            Route::patch('tasks/{task}', [TaskController::class, 'update'])->whereUuid('task')->middleware('permission:workspace.view')->name('tasks.update');
            Route::delete('tasks/{task}', [TaskController::class, 'destroy'])->whereUuid('task')->middleware('permission:workspace.view')->name('tasks.destroy');
            Route::get('audit-events', [AuditEventController::class, 'index'])->middleware('permission:audit.view')->name('audit-events.index');

            // Automation: workflows, runs, approvals and stop switches.
            // Advertising Management Suite (Track 3 — official APIs only, zero simulated data in runtime).
            Route::prefix('advertising')->middleware('feature:advertising')->group(function (): void {
                $id = '[0-9a-fA-F-]{36}';
                Route::get('providers', [AdvertisingController::class, 'providers'])->middleware('permission:ads.view')->name('advertising.providers.index');
                Route::get('audit-logs', [AdvertisingController::class, 'auditLogs'])->middleware('permission:ads.view')->name('advertising.audit-logs.index');
                Route::get('fx-rates', [AdvertisingController::class, 'fxRates'])->middleware('permission:ads.reports.view')->name('advertising.fx-rates.index');

                Route::get('accounts', [AdvertisingController::class, 'accounts'])->middleware('permission:ads.accounts.view')->name('advertising.accounts.index');
                Route::post('accounts/connect', [AdvertisingController::class, 'connect'])->middleware(['permission:ads.accounts.connect', 'throttle:oauth-start'])->name('advertising.accounts.connect');
                Route::get('accounts/{accountId}', [AdvertisingController::class, 'showAccount'])->where('accountId', $id)->middleware('permission:ads.accounts.view')->name('advertising.accounts.show');
                Route::delete('accounts/{accountId}', [AdvertisingController::class, 'disconnectAccount'])->where('accountId', $id)->middleware('permission:ads.accounts.disconnect')->name('advertising.accounts.destroy');
                Route::get('accounts/{accountId}/capabilities', [AdvertisingController::class, 'capabilities'])->where('accountId', $id)->middleware('permission:ads.accounts.view')->name('advertising.accounts.capabilities');
                Route::post('accounts/{accountId}/sync', [AdvertisingCampaignController::class, 'syncAccount'])->where('accountId', $id)->middleware('permission:ads.accounts.manage')->name('advertising.accounts.sync');

                Route::get('campaigns', [AdvertisingCampaignController::class, 'index'])->middleware('permission:ads.campaigns.view')->name('advertising.campaigns.index');
                Route::post('campaigns', [AdvertisingCampaignController::class, 'store'])->middleware('permission:ads.campaigns.create')->name('advertising.campaigns.store');
                Route::get('campaigns/{campaignId}', [AdvertisingCampaignController::class, 'show'])->where('campaignId', $id)->middleware('permission:ads.campaigns.view')->name('advertising.campaigns.show');
                Route::patch('campaigns/{campaignId}', [AdvertisingCampaignController::class, 'update'])->where('campaignId', $id)->middleware('permission:ads.campaigns.edit')->name('advertising.campaigns.update');
                Route::post('campaigns/{campaignId}/validate', [AdvertisingCampaignController::class, 'validateCampaign'])->where('campaignId', $id)->middleware('permission:ads.campaigns.edit')->name('advertising.campaigns.validate');
                Route::post('campaigns/{campaignId}/publish', [AdvertisingCampaignController::class, 'publish'])->where('campaignId', $id)->middleware('permission:ads.campaigns.publish')->name('advertising.campaigns.publish');
                Route::post('campaigns/{campaignId}/pause', [AdvertisingCampaignController::class, 'pause'])->where('campaignId', $id)->middleware('permission:ads.campaigns.pause')->name('advertising.campaigns.pause');
                Route::post('campaigns/{campaignId}/resume', [AdvertisingCampaignController::class, 'resume'])->where('campaignId', $id)->middleware('permission:ads.campaigns.publish')->name('advertising.campaigns.resume');
                Route::post('campaigns/{campaignId}/reconcile', [AdvertisingCampaignController::class, 'reconcile'])->where('campaignId', $id)->middleware('permission:ads.campaigns.publish')->name('advertising.campaigns.reconcile');

                Route::get('briefs', [AdvertisingBuilderController::class, 'listBriefs'])->middleware('permission:ads.campaigns.view')->name('advertising.briefs.index');
                Route::post('briefs', [AdvertisingBuilderController::class, 'storeBrief'])->middleware('permission:ads.campaigns.create')->name('advertising.briefs.store');
                Route::get('briefs/{briefId}', [AdvertisingBuilderController::class, 'showBrief'])->where('briefId', $id)->middleware('permission:ads.campaigns.view')->name('advertising.briefs.show');
                Route::post('briefs/{briefId}/launch', [AdvertisingBuilderController::class, 'launchBrief'])->where('briefId', $id)->middleware('permission:ads.campaigns.publish')->name('advertising.briefs.launch');

                Route::get('creatives', [AdvertisingBuilderController::class, 'listCreatives'])->middleware('permission:ads.campaigns.view|ads.creatives.manage')->name('advertising.creatives.index');
                Route::post('creatives', [AdvertisingBuilderController::class, 'storeCreative'])->middleware('permission:ads.creatives.manage')->name('advertising.creatives.store');
                Route::post('creatives/from-post', [AdvertisingBuilderController::class, 'promotePost'])->middleware('permission:ads.creatives.manage')->name('advertising.creatives.from-post');
                Route::post('creatives/{creativeId}/validate', [AdvertisingBuilderController::class, 'validateCreative'])->where('creativeId', $id)->middleware('permission:ads.creatives.manage')->name('advertising.creatives.validate');
                Route::get('creatives/{creativeId}/previews', [AdvertisingBuilderController::class, 'previews'])->where('creativeId', $id)->middleware('permission:ads.campaigns.view|ads.creatives.manage')->name('advertising.creatives.previews');

                Route::get('audiences', [AdvertisingGrowthController::class, 'listAudiences'])->middleware('permission:ads.audiences.view')->name('advertising.audiences.index');
                Route::post('audiences', [AdvertisingGrowthController::class, 'storeAudience'])->middleware('permission:ads.audiences.manage')->name('advertising.audiences.store');

                Route::get('tracking', [AdvertisingGrowthController::class, 'listTracking'])->middleware('permission:ads.conversions.view')->name('advertising.tracking.index');
                Route::post('tracking', [AdvertisingGrowthController::class, 'storeTracking'])->middleware('permission:ads.conversions.manage')->name('advertising.tracking.store');
                Route::post('tracking/events', [AdvertisingGrowthController::class, 'recordEvent'])->middleware('permission:ads.conversions.manage')->name('advertising.tracking.events.store');
                Route::post('tracking/utm', [AdvertisingGrowthController::class, 'buildUtm'])->middleware('permission:ads.conversions.view')->name('advertising.tracking.utm');

                Route::get('leads', [AdvertisingGrowthController::class, 'listLeads'])->middleware('permission:ads.leads.view')->name('advertising.leads.index');
                Route::patch('leads/{leadId}', [AdvertisingGrowthController::class, 'updateLead'])->where('leadId', $id)->middleware('permission:ads.leads.manage')->name('advertising.leads.update');
                Route::post('leads/{leadId}/sync-crm', [AdvertisingGrowthController::class, 'syncLeadToCrm'])->where('leadId', $id)->middleware('permission:ads.leads.manage')->name('advertising.leads.sync-crm');

                Route::get('rules', [AdvertisingAutomationController::class, 'listRules'])->middleware('permission:ads.automation.view')->name('advertising.rules.index');
                Route::post('rules', [AdvertisingAutomationController::class, 'storeRule'])->middleware('permission:ads.automation.manage')->name('advertising.rules.store');
                Route::post('rules/{ruleId}/dry-run', [AdvertisingAutomationController::class, 'dryRunRule'])->where('ruleId', $id)->middleware('permission:ads.automation.view')->name('advertising.rules.dry-run');

                Route::get('recommendations', [AdvertisingAutomationController::class, 'listRecommendations'])->middleware('permission:ads.optimization.view')->name('advertising.recommendations.index');
                Route::post('recommendations/{recommendationId}/execute', [AdvertisingAutomationController::class, 'executeRecommendation'])->where('recommendationId', $id)->middleware('permission:ads.optimization.execute')->name('advertising.recommendations.execute');

                Route::get('guardrails', [AdvertisingController::class, 'guardrails'])->middleware('permission:ads.budgets.view')->name('advertising.guardrails.index');
                Route::put('guardrails', [AdvertisingController::class, 'upsertGuardrail'])->middleware('permission:ads.budgets.manage')->name('advertising.guardrails.upsert');
            });

            // CRM Core (feature flag "crm"): deterministic identity resolution, pipelines, unified timeline, and CrmSyncPort.
            Route::prefix('crm')->middleware('feature:crm')->group(function (): void {
                $id = '[0-9a-fA-F-]{36}';
                Route::middleware('permission:crm.view')->group(function () use ($id): void {
                    Route::get('contacts', [CrmController::class, 'contacts'])->name('crm.contacts.index');
                    Route::get('contacts/{contactId}', [CrmController::class, 'showContact'])->where('contactId', $id)->name('crm.contacts.show');
                    Route::post('contacts/{contactId}/ai-brief', [CrmController::class, 'aiBrief'])->where('contactId', $id)->name('crm.contacts.ai-brief');
                    Route::get('companies', [CrmController::class, 'companies'])->name('crm.companies.index');
                    Route::get('pipelines', [CrmController::class, 'pipelines'])->name('crm.pipelines.index');
                    Route::get('deals', [CrmController::class, 'deals'])->name('crm.deals.index');
                });
                Route::get('contacts/export', [CrmController::class, 'exportContacts'])->middleware(['permission:crm.export', 'throttle:analytics-export'])->name('crm.contacts.export');
                Route::middleware('permission:crm.manage')->group(function () use ($id): void {
                    Route::post('contacts', [CrmController::class, 'storeContact'])->name('crm.contacts.store');
                    Route::patch('contacts/{contactId}', [CrmController::class, 'updateContact'])->where('contactId', $id)->name('crm.contacts.update');
                    Route::delete('contacts/{contactId}', [CrmController::class, 'destroyContact'])->where('contactId', $id)->name('crm.contacts.destroy');
                    Route::post('contacts/{contactId}/merge', [CrmController::class, 'mergeContact'])->where('contactId', $id)->name('crm.contacts.merge');
                    Route::post('contacts/{contactId}/timeline', [CrmController::class, 'addTimeline'])->where('contactId', $id)->name('crm.contacts.timeline');
                    Route::post('companies', [CrmController::class, 'storeCompany'])->name('crm.companies.store');
                    Route::patch('companies/{companyId}', [CrmController::class, 'updateCompany'])->where('companyId', $id)->name('crm.companies.update');
                    Route::delete('companies/{companyId}', [CrmController::class, 'destroyCompany'])->where('companyId', $id)->name('crm.companies.destroy');
                    Route::post('pipelines', [CrmController::class, 'storePipeline'])->name('crm.pipelines.store');
                    Route::post('deals', [CrmController::class, 'storeDeal'])->name('crm.deals.store');
                    Route::patch('deals/{dealId}', [CrmController::class, 'updateDeal'])->where('dealId', $id)->name('crm.deals.update');
                    Route::delete('deals/{dealId}', [CrmController::class, 'destroyDeal'])->where('dealId', $id)->name('crm.deals.destroy');
                });
            });

            // Growth hub (feature flag "growth"): cross-service views read through each module's own
            // permissions; plans need growth.manage.
            Route::prefix('growth')->middleware('feature:growth')->group(function (): void {
                $id = '[0-9a-fA-F-]{36}';
                Route::middleware('permission:workspace.view')->group(function () use ($id): void {
                    Route::get('map', [GrowthController::class, 'map'])->name('growth.map');
                    Route::get('plans', [GrowthController::class, 'plans'])->name('growth.plans.index');
                    Route::get('plans/{plan}', [GrowthController::class, 'showPlan'])->where('plan', $id)->name('growth.plans.show');
                    Route::get('assets', [GrowthController::class, 'assets'])->name('growth.assets');
                    Route::get('activity', [GrowthController::class, 'activity'])->name('growth.activity');
                    Route::get('metrics', [GrowthController::class, 'metrics'])->name('growth.metrics');
                    Route::get('usage', [GrowthController::class, 'usage'])->name('growth.usage');
                });
                Route::get('costs', [GrowthController::class, 'costs'])->middleware('permission:billing.manage')->name('growth.costs');
                Route::middleware('permission:growth.manage')->group(function () use ($id): void {
                    Route::get('candidates', [GrowthController::class, 'candidates'])->name('growth.candidates');
                    Route::post('plans', [GrowthController::class, 'storePlan'])->name('growth.plans.store');
                    Route::patch('plans/{plan}', [GrowthController::class, 'updatePlan'])->where('plan', $id)->name('growth.plans.update');
                    Route::delete('plans/{plan}', [GrowthController::class, 'destroyPlan'])->where('plan', $id)->name('growth.plans.destroy');
                    Route::post('plans/{plan}/items', [GrowthController::class, 'addItem'])->where('plan', $id)->name('growth.items.store');
                    Route::delete('plans/{plan}/items/{item}', [GrowthController::class, 'removeItem'])->where(['plan' => $id, 'item' => $id])->name('growth.items.destroy');
                });
            });
            // Local presence and reviews (feature flag "gbp"; fixture-only until the Google policy gate clears).
            Route::prefix('local-presence')->middleware('feature:gbp')->group(function (): void {
                $id = '[0-9a-fA-F-]{36}';
                Route::middleware('permission:inbox.moderate|location.manage|review.reply')->group(function () use ($id): void {
                    Route::get('/', [LocalPresenceController::class, 'overview'])->name('gbp.overview');
                    Route::get('locations/{location}', [LocalPresenceController::class, 'showLocation'])->where('location', $id)->name('gbp.locations.show');
                    Route::get('reviews', [LocalPresenceController::class, 'reviewList'])->name('gbp.reviews.index');
                    Route::get('reviews/{review}', [LocalPresenceController::class, 'showReview'])->where('review', $id)->name('gbp.reviews.show');
                });
                Route::post('connections/{connection}/sync', [LocalPresenceController::class, 'sync'])->where('connection', $id)->middleware(['permission:location.manage|review.reply', 'throttle:20,1'])->name('gbp.sync');
                Route::middleware('permission:location.manage')->group(function () use ($id): void {
                    Route::patch('locations/{location}', [LocalPresenceController::class, 'updateLocation'])->where('location', $id)->name('gbp.locations.update');
                    Route::post('locations/{location}/changes', [LocalPresenceController::class, 'draftChange'])->where('location', $id)->name('gbp.changes.store');
                    Route::post('changes/{change}/submit', [LocalPresenceController::class, 'submitChange'])->where('change', $id)->name('gbp.changes.submit');
                    Route::delete('changes/{change}', [LocalPresenceController::class, 'discardChange'])->where('change', $id)->name('gbp.changes.destroy');
                    Route::post('fixture/reviews', [LocalPresenceController::class, 'fixtureReview'])->name('gbp.fixture.review');
                });
                Route::post('reviews/{review}/drafts', [LocalPresenceController::class, 'draftReply'])->where('review', $id)->middleware('permission:inbox.moderate|review.reply')->name('gbp.replies.draft');
                Route::patch('reviews/{review}', [LocalPresenceController::class, 'updateReview'])->where('review', $id)->middleware('permission:inbox.moderate|review.reply')->name('gbp.reviews.update');
                Route::middleware('permission:location.manage|review.reply')->group(function () use ($id): void {
                    Route::get('campaigns', [LocalPresenceController::class, 'campaigns'])->name('gbp.campaigns.index');
                    Route::post('campaigns', [LocalPresenceController::class, 'storeCampaign'])->name('gbp.campaigns.store');
                    Route::patch('campaigns/{campaign}', [LocalPresenceController::class, 'updateCampaign'])->where('campaign', $id)->name('gbp.campaigns.update');
                    Route::delete('campaigns/{campaign}', [LocalPresenceController::class, 'destroyCampaign'])->where('campaign', $id)->name('gbp.campaigns.destroy');
                });
                Route::middleware('permission:review.reply')->group(function () use ($id): void {
                    Route::post('replies/{reply}/approve', [LocalPresenceController::class, 'approveReply'])->where('reply', $id)->name('gbp.replies.approve');
                    Route::post('replies/{reply}/send', [LocalPresenceController::class, 'sendReply'])->where('reply', $id)->middleware('throttle:30,1')->name('gbp.replies.send');
                    Route::delete('reviews/{review}/reply', [LocalPresenceController::class, 'deleteReply'])->where('review', $id)->name('gbp.replies.destroy');
                });
                Route::middleware('permission:connection.manage')->group(function () use ($id): void {
                    Route::post('connections', [LocalPresenceController::class, 'connect'])->name('gbp.connections.store');
                    Route::delete('connections/{connection}', [LocalPresenceController::class, 'disconnect'])->where('connection', $id)->name('gbp.connections.destroy');
                });
            });
            // Website Studio (feature flag "website"): website.edit drafts; website.publish approves, reads
            // submissions, manages domains and publishes; hosting credentials need connection.manage.
            Route::prefix('websites')->middleware('feature:website')->group(function (): void {
                $id = '[0-9a-fA-F-]{36}';
                Route::middleware('permission:website.edit|website.publish')->group(function () use ($id): void {
                    Route::get('/', [WebsiteController::class, 'index'])->name('websites.index');
                    Route::get('templates', [WebsiteExtrasController::class, 'templates'])->name('websites.templates.index');
                    Route::get('{project}', [WebsiteController::class, 'show'])->where('project', $id)->name('websites.show');
                    Route::get('{project}/collections', [WebsiteExtrasController::class, 'collections'])->where('project', $id)->name('websites.collections.index');
                    Route::get('{project}/collections/{collection}/entries', [WebsiteExtrasController::class, 'entries'])->where(['project' => $id, 'collection' => $id])->name('websites.collections.entries.index');
                    Route::get('{project}/analytics', [WebsiteExtrasController::class, 'analytics'])->where('project', $id)->name('websites.analytics');
                    Route::get('{project}/pages/{page}', [WebsiteController::class, 'showPage'])->where(['project' => $id, 'page' => $id])->name('websites.pages.show');
                    Route::get('{project}/pages/{page}/preview', [WebsiteController::class, 'preview'])->where(['project' => $id, 'page' => $id])->name('websites.pages.preview');
                    Route::get('{project}/inspection', [WebsiteController::class, 'inspection'])->where('project', $id)->name('websites.inspection');
                    Route::get('{project}/releases', [WebsiteController::class, 'releaseList'])->where('project', $id)->name('websites.releases.index');
                });
                Route::middleware('permission:website.edit')->group(function () use ($id): void {
                    Route::post('/', [WebsiteController::class, 'store'])->name('websites.store');
                    Route::post('templates', [WebsiteExtrasController::class, 'storeTemplate'])->name('websites.templates.store');
                    Route::delete('templates/{template}', [WebsiteExtrasController::class, 'destroyTemplate'])->where('template', $id)->name('websites.templates.destroy');
                    Route::post('{project}/pages/from-template', [WebsiteExtrasController::class, 'createPageFromTemplate'])->where('project', $id)->name('websites.pages.from-template');
                    Route::post('{project}/collections', [WebsiteExtrasController::class, 'storeCollection'])->where('project', $id)->name('websites.collections.store');
                    Route::patch('{project}/collections/{collection}', [WebsiteExtrasController::class, 'updateCollection'])->where(['project' => $id, 'collection' => $id])->name('websites.collections.update');
                    Route::delete('{project}/collections/{collection}', [WebsiteExtrasController::class, 'destroyCollection'])->where(['project' => $id, 'collection' => $id])->name('websites.collections.destroy');
                    Route::post('{project}/collections/{collection}/entries', [WebsiteExtrasController::class, 'storeEntry'])->where(['project' => $id, 'collection' => $id])->name('websites.collections.entries.store');
                    Route::patch('{project}/collections/{collection}/entries/{entry}', [WebsiteExtrasController::class, 'updateEntry'])->where(['project' => $id, 'collection' => $id, 'entry' => $id])->name('websites.collections.entries.update');
                    Route::delete('{project}/collections/{collection}/entries/{entry}', [WebsiteExtrasController::class, 'destroyEntry'])->where(['project' => $id, 'collection' => $id, 'entry' => $id])->name('websites.collections.entries.destroy');
                    Route::patch('{project}', [WebsiteController::class, 'update'])->where('project', $id)->name('websites.update');
                    Route::post('{project}/plan', [WebsiteController::class, 'plan'])->where('project', $id)->name('websites.plan');
                    Route::post('{project}/pages', [WebsiteController::class, 'storePage'])->where('project', $id)->name('websites.pages.store');
                    Route::post('{project}/pages/order', [WebsiteController::class, 'reorder'])->where('project', $id)->name('websites.pages.reorder');
                    Route::patch('{project}/pages/{page}', [WebsiteController::class, 'updatePage'])->where(['project' => $id, 'page' => $id])->name('websites.pages.update');
                    Route::delete('{project}/pages/{page}', [WebsiteController::class, 'destroyPage'])->where(['project' => $id, 'page' => $id])->name('websites.pages.destroy');
                    Route::post('{project}/pages/{page}/submit', [WebsiteController::class, 'submit'])->where(['project' => $id, 'page' => $id])->name('websites.pages.submit');
                    Route::post('{project}/pages/{page}/revisions/{revision}/restore', [WebsiteController::class, 'restoreRevision'])->where(['project' => $id, 'page' => $id, 'revision' => $id])->name('websites.pages.restore');
                    Route::post('{project}/redirects', [WebsiteController::class, 'storeRedirect'])->where('project', $id)->name('websites.redirects.store');
                    Route::patch('{project}/redirects/{redirect}', [WebsiteController::class, 'updateRedirect'])->where(['project' => $id, 'redirect' => $id])->name('websites.redirects.update');
                    Route::delete('{project}/redirects/{redirect}', [WebsiteController::class, 'destroyRedirect'])->where(['project' => $id, 'redirect' => $id])->name('websites.redirects.destroy');
                    Route::post('{project}/forms', [WebsiteController::class, 'storeForm'])->where('project', $id)->name('websites.forms.store');
                    Route::patch('{project}/forms/{form}', [WebsiteController::class, 'updateForm'])->where(['project' => $id, 'form' => $id])->name('websites.forms.update');
                    Route::delete('{project}/forms/{form}', [WebsiteController::class, 'destroyForm'])->where(['project' => $id, 'form' => $id])->name('websites.forms.destroy');
                    Route::post('{project}/milestones', [WebsiteController::class, 'storeMilestone'])->where('project', $id)->name('websites.milestones.store');
                    Route::patch('{project}/milestones/{milestone}', [WebsiteController::class, 'updateMilestone'])->where(['project' => $id, 'milestone' => $id])->name('websites.milestones.update');
                    Route::delete('{project}/milestones/{milestone}', [WebsiteController::class, 'destroyMilestone'])->where(['project' => $id, 'milestone' => $id])->name('websites.milestones.destroy');
                });
                Route::middleware('permission:website.publish')->group(function () use ($id): void {
                    Route::get('{project}/export', [WebsiteExtrasController::class, 'exportHandover'])->where('project', $id)->name('websites.export');
                    Route::delete('{project}', [WebsiteController::class, 'destroy'])->where('project', $id)->name('websites.destroy');
                    Route::post('{project}/pages/{page}/review', [WebsiteController::class, 'review'])->where(['project' => $id, 'page' => $id])->name('websites.pages.review');
                    Route::get('{project}/forms/{form}/submissions', [WebsiteController::class, 'submissions'])->where(['project' => $id, 'form' => $id])->name('websites.submissions.index');
                    Route::get('{project}/forms/{form}/submissions/export', [WebsiteController::class, 'exportSubmissions'])->where(['project' => $id, 'form' => $id])->name('websites.submissions.export');
                    Route::patch('{project}/submissions/{submission}', [WebsiteController::class, 'updateSubmission'])->where(['project' => $id, 'submission' => $id])->name('websites.submissions.update');
                    Route::delete('{project}/submissions/{submission}', [WebsiteController::class, 'destroySubmission'])->where(['project' => $id, 'submission' => $id])->name('websites.submissions.destroy');
                    Route::post('{project}/domains', [WebsiteController::class, 'storeDomain'])->where('project', $id)->name('websites.domains.store');
                    Route::post('{project}/domains/{domain}/verify', [WebsiteController::class, 'verifyDomain'])->where(['project' => $id, 'domain' => $id])->middleware('throttle:30,1')->name('websites.domains.verify');
                    Route::post('{project}/domains/{domain}/token', [WebsiteController::class, 'domainToken'])->where(['project' => $id, 'domain' => $id])->name('websites.domains.token');
                    Route::delete('{project}/domains/{domain}', [WebsiteController::class, 'destroyDomain'])->where(['project' => $id, 'domain' => $id])->name('websites.domains.destroy');
                    Route::post('{project}/releases', [WebsiteController::class, 'storeRelease'])->where('project', $id)->middleware('throttle:20,1')->name('websites.releases.store');
                    Route::post('{project}/releases/{release}/rollback', [WebsiteController::class, 'rollback'])->where(['project' => $id, 'release' => $id])->name('websites.releases.rollback');
                    Route::post('{project}/health', [WebsiteController::class, 'health'])->where('project', $id)->middleware('throttle:10,1')->name('websites.health');
                });
                Route::post('{project}/hosting', [WebsiteController::class, 'connectHosting'])->where('project', $id)->middleware('permission:connection.manage')->name('websites.hosting');
            });
            // WhatsApp (feature flag "whatsapp"): inbox work needs inbox.moderate; templates, flows and campaigns need whatsapp.manage.
            Route::prefix('whatsapp')->middleware('feature:whatsapp')->group(function (): void {
                $id = '[0-9a-fA-F-]{36}';
                Route::middleware('permission:inbox.moderate|whatsapp.manage')->group(function (): void {
                    Route::get('/', [WhatsAppController::class, 'overview'])->name('whatsapp.overview');
                    Route::get('templates', [WhatsAppController::class, 'templates'])->name('whatsapp.templates.index');
                });
                Route::middleware('permission:inbox.moderate')->group(function () use ($id): void {
                    Route::get('conversations', [WhatsAppController::class, 'conversations'])->name('whatsapp.conversations.index');
                    Route::post('conversations', [WhatsAppController::class, 'startConversation'])->name('whatsapp.conversations.store');
                    Route::get('conversations/{conversation}', [WhatsAppController::class, 'showConversation'])->where('conversation', $id)->name('whatsapp.conversations.show');
                    Route::patch('conversations/{conversation}', [WhatsAppController::class, 'updateConversation'])->where('conversation', $id)->name('whatsapp.conversations.update');
                    Route::post('conversations/{conversation}/messages', [WhatsAppController::class, 'send'])->where('conversation', $id)->middleware('throttle:60,1')->name('whatsapp.conversations.send');
                    Route::get('contacts', [WhatsAppController::class, 'contacts'])->name('whatsapp.contacts.index');
                    Route::post('contacts', [WhatsAppController::class, 'storeContact'])->name('whatsapp.contacts.store');
                    Route::get('contacts/{contact}', [WhatsAppController::class, 'showContact'])->where('contact', $id)->name('whatsapp.contacts.show');
                    Route::patch('contacts/{contact}', [WhatsAppController::class, 'updateContact'])->where('contact', $id)->name('whatsapp.contacts.update');
                    Route::post('contacts/{contact}/consent', [WhatsAppController::class, 'recordConsent'])->where('contact', $id)->name('whatsapp.contacts.consent');
                    Route::post('contacts/{contact}/suppression', [WhatsAppController::class, 'suppress'])->where('contact', $id)->name('whatsapp.contacts.suppress');
                    Route::get('conversations/{conversation}/notes', [WhatsAppController::class, 'notes'])->where('conversation', $id)->name('whatsapp.notes.index');
                    Route::post('conversations/{conversation}/notes', [WhatsAppController::class, 'storeNote'])->where('conversation', $id)->name('whatsapp.notes.store');
                    Route::post('conversations/{conversation}/suggest', [WhatsAppController::class, 'suggest'])->where('conversation', $id)->middleware(['permission:content.create', 'throttle:ai-generations'])->name('whatsapp.conversations.suggest');
                });
                Route::middleware('permission:inbox.moderate|whatsapp.manage')->group(function () use ($id): void {
                    Route::get('saved-replies', [WhatsAppController::class, 'savedReplies'])->name('whatsapp.saved-replies.index');
                    Route::post('saved-replies', [WhatsAppController::class, 'storeSavedReply'])->name('whatsapp.saved-replies.store');
                    Route::delete('saved-replies/{savedReply}', [WhatsAppController::class, 'destroySavedReply'])->where('savedReply', $id)->name('whatsapp.saved-replies.destroy');
                });
                Route::middleware('permission:connection.manage')->group(function () use ($id): void {
                    Route::post('numbers', [WhatsAppController::class, 'connect'])->name('whatsapp.numbers.store');
                    Route::delete('numbers/{number}', [WhatsAppController::class, 'disconnect'])->where('number', $id)->name('whatsapp.numbers.destroy');
                });
                Route::middleware('permission:whatsapp.manage')->group(function () use ($id): void {
                    Route::post('templates', [WhatsAppController::class, 'storeTemplate'])->name('whatsapp.templates.store');
                    Route::get('templates/{template}', [WhatsAppController::class, 'showTemplate'])->where('template', $id)->name('whatsapp.templates.show');
                    Route::patch('templates/{template}', [WhatsAppController::class, 'updateTemplate'])->where('template', $id)->name('whatsapp.templates.update');
                    Route::post('templates/{template}/submit', [WhatsAppController::class, 'submitTemplate'])->where('template', $id)->name('whatsapp.templates.submit');
                    Route::get('flows', [WhatsAppController::class, 'flows'])->name('whatsapp.flows.index');
                    Route::post('flows', [WhatsAppController::class, 'storeFlow'])->name('whatsapp.flows.store');
                    Route::patch('flows/{flow}', [WhatsAppController::class, 'updateFlow'])->where('flow', $id)->name('whatsapp.flows.update');
                    Route::post('flows/{flow}/status', [WhatsAppController::class, 'flowStatus'])->where('flow', $id)->name('whatsapp.flows.status');
                    Route::get('campaigns', [WhatsAppController::class, 'campaigns'])->name('whatsapp.campaigns.index');
                    Route::post('campaigns', [WhatsAppController::class, 'storeCampaign'])->name('whatsapp.campaigns.store');
                    Route::get('campaigns/{campaign}', [WhatsAppController::class, 'showCampaign'])->where('campaign', $id)->name('whatsapp.campaigns.show');
                    Route::post('campaigns/{campaign}/launch', [WhatsAppController::class, 'launchCampaign'])->where('campaign', $id)->name('whatsapp.campaigns.launch');
                    Route::post('campaigns/{campaign}/test', [WhatsAppController::class, 'testCampaign'])->where('campaign', $id)->name('whatsapp.campaigns.test');
                    Route::post('simulated/inbound', [WhatsAppController::class, 'simulateInbound'])->name('whatsapp.simulated.inbound');
                });
            });

            // UGC (feature flag "ugc"): the brand side needs ugc.manage; invited creators have ugc.submit.
            Route::prefix('ugc')->middleware('feature:ugc')->group(function (): void {
                $id = '[0-9a-fA-F-]{36}';
                Route::get('catalog', [UgcController::class, 'catalog'])->middleware('permission:ugc.manage|ugc.submit')->name('ugc.catalog');
                Route::middleware('permission:ugc.manage')->group(function () use ($id): void {
                    Route::get('rights/expiring', [UgcController::class, 'expiringRights'])->name('ugc.rights.expiring');
                    Route::get('library/videos', [UgcController::class, 'libraryVideos'])->name('ugc.library.videos');
                    Route::get('deliverables/{deliverable}/usage', [UgcController::class, 'usage'])->where('deliverable', $id)->name('ugc.deliverables.usage');
                    Route::get('creators', [UgcController::class, 'creators'])->name('ugc.creators.index');
                    Route::post('creators', [UgcController::class, 'storeCreator'])->name('ugc.creators.store');
                    Route::patch('creators/{creator}', [UgcController::class, 'updateCreator'])->where('creator', $id)->name('ugc.creators.update');
                    Route::get('campaigns', [UgcController::class, 'campaigns'])->name('ugc.campaigns.index');
                    Route::post('campaigns', [UgcController::class, 'storeCampaign'])->name('ugc.campaigns.store');
                    Route::get('campaigns/{campaign}', [UgcController::class, 'showCampaign'])->where('campaign', $id)->name('ugc.campaigns.show');
                    Route::patch('campaigns/{campaign}', [UgcController::class, 'updateCampaign'])->where('campaign', $id)->name('ugc.campaigns.update');
                    Route::post('campaigns/{campaign}/open', [UgcController::class, 'openCampaign'])->where('campaign', $id)->name('ugc.campaigns.open');
                    Route::post('campaigns/{campaign}/close', [UgcController::class, 'closeCampaign'])->where('campaign', $id)->name('ugc.campaigns.close');
                    Route::post('campaigns/{campaign}/participants', [UgcController::class, 'invite'])->where('campaign', $id)->name('ugc.participants.store');
                    Route::patch('participants/{participant}', [UgcController::class, 'updateParticipant'])->where('participant', $id)->name('ugc.participants.update');
                    Route::post('campaigns/{campaign}/licences', [UgcController::class, 'proposeRights'])->where('campaign', $id)->name('ugc.licences.store');
                    Route::post('licences/{grant}/revoke', [UgcController::class, 'revokeRights'])->where('grant', $id)->name('ugc.licences.revoke');
                    Route::post('campaigns/{campaign}/releases', [UgcController::class, 'addRelease'])->where('campaign', $id)->name('ugc.releases.store');
                    Route::post('campaigns/{campaign}/milestones', [UgcController::class, 'addMilestone'])->where('campaign', $id)->name('ugc.milestones.store');
                    Route::patch('milestones/{milestone}', [UgcController::class, 'updateMilestone'])->where('milestone', $id)->name('ugc.milestones.update');
                    Route::post('deliverables/{deliverable}/{decision}', [UgcController::class, 'decide'])->where('deliverable', $id)->whereIn('decision', ['approve', 'request-changes', 'reject', 'add-to-library'])->name('ugc.deliverables.decide');
                    Route::post('evidence/uploads', [UgcController::class, 'startUpload'])->middleware('throttle:media-uploads')->name('ugc.evidence.uploads');
                });
                Route::middleware('permission:ugc.manage|ugc.submit')->group(function () use ($id): void {
                    Route::get('campaigns/{campaign}/deliverables', [UgcController::class, 'deliverables'])->where('campaign', $id)->name('ugc.deliverables.index');
                    Route::get('deliverables/{deliverable}', [UgcController::class, 'showDeliverable'])->where('deliverable', $id)->name('ugc.deliverables.show');
                    Route::post('deliverables/{deliverable}/comments', [UgcController::class, 'comment'])->where('deliverable', $id)->name('ugc.deliverables.comment');
                    Route::get('files/{file}', [UgcController::class, 'showFile'])->where('file', $id)->name('ugc.files.show');
                    Route::post('files/{file}/complete', [UgcController::class, 'completeUpload'])->where('file', $id)->name('ugc.files.complete');
                });
                Route::middleware('permission:ugc.submit')->group(function () use ($id): void {
                    Route::get('my/campaigns', [UgcController::class, 'myCampaigns'])->name('ugc.my.index');
                    Route::get('my/campaigns/{campaign}', [UgcController::class, 'myCampaign'])->where('campaign', $id)->name('ugc.my.show');
                    Route::post('my/campaigns/{campaign}/respond', [UgcController::class, 'respond'])->where('campaign', $id)->name('ugc.my.respond');
                    Route::post('my/campaigns/{campaign}/uploads', [UgcController::class, 'startUpload'])->where('campaign', $id)->middleware('throttle:media-uploads')->name('ugc.my.uploads');
                    Route::post('my/campaigns/{campaign}/deliverables', [UgcController::class, 'submit'])->where('campaign', $id)->name('ugc.my.submit');
                    Route::post('deliverables/{deliverable}/revisions', [UgcController::class, 'revise'])->where('deliverable', $id)->name('ugc.deliverables.revise');
                    Route::post('licences/{grant}/accept', [UgcController::class, 'acceptRights'])->where('grant', $id)->name('ugc.licences.accept');
                });
            });

            // Billing: plan, limits and credits for everyone; money matters for billing managers.
            Route::get('billing', [BillingController::class, 'overview'])->middleware('permission:workspace.view')->name('billing.overview');
            Route::get('billing/plans', [BillingController::class, 'plans'])->middleware('permission:workspace.view')->name('billing.plans');
            Route::get('demo/progress', [DemoController::class, 'progress'])->middleware('permission:workspace.view')->name('demo.progress');
            Route::middleware('permission:billing.manage')->group(function (): void {
                Route::post('billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:20,1')->name('billing.checkout');
                Route::post('billing/credits/checkout', [BillingController::class, 'buyCredits'])->middleware('throttle:20,1')->name('billing.credits.checkout');
                Route::post('billing/subscription/change', [BillingController::class, 'changePlan'])->name('billing.subscription.change');
                Route::post('billing/subscription/renew', [BillingController::class, 'renewPrepaid'])->middleware('throttle:20,1')->name('billing.subscription.renew');
                Route::post('billing/subscription/cancel', [BillingController::class, 'cancel'])->name('billing.subscription.cancel');
                Route::post('billing/subscription/resume', [BillingController::class, 'resume'])->name('billing.subscription.resume');
                Route::post('billing/portal', [BillingController::class, 'portal'])->name('billing.portal');
                Route::get('billing/invoices', [BillingController::class, 'invoices'])->name('billing.invoices');
                Route::get('billing/simulated/checkout/{session}', [BillingController::class, 'simulatedSession'])->whereUuid('session')->name('billing.simulated.session');
                Route::post('billing/simulated/checkout/{session}/complete', [BillingController::class, 'simulatedComplete'])->whereUuid('session')->name('billing.simulated.complete');
                Route::post('billing/simulated/renew', [BillingController::class, 'simulatedRenew'])->name('billing.simulated.renew');
            });

            // Agency: client workspaces and white-label branding.
            Route::middleware('permission:workspace.manage')->group(function (): void {
                Route::get('clients', [AgencyController::class, 'index'])->name('agency.clients.index');
                Route::post('clients', [AgencyController::class, 'store'])->name('agency.clients.store');
                Route::patch('clients/{client}', [AgencyController::class, 'update'])->whereUuid('client')->name('agency.clients.update');
                Route::post('clients/{client}/release', [AgencyController::class, 'release'])->whereUuid('client')->name('agency.clients.release');
                Route::get('white-label', [AgencyController::class, 'showWhiteLabel'])->name('agency.white-label.show');
                Route::put('white-label', [AgencyController::class, 'updateWhiteLabel'])->name('agency.white-label.update');
                Route::put('white-label/domain', [AgencyController::class, 'setDomain'])->name('agency.white-label.domain.set');
                Route::post('white-label/domain/verify', [AgencyController::class, 'verifyDomain'])->middleware('throttle:10,1')->name('agency.white-label.domain.verify');
                Route::delete('white-label/domain', [AgencyController::class, 'removeDomain'])->name('agency.white-label.domain.remove');
            });

            Route::get('automation/catalog', [AutomationController::class, 'catalog'])->middleware('permission:brand.view')->name('automation.catalog');
            Route::get('automation', [AutomationController::class, 'overview'])->middleware('permission:brand.view')->name('automation.overview');
            Route::get('automation/approvals', [AutomationController::class, 'approvals'])->middleware('permission:brand.view')->name('automation.approvals');
            Route::get('automation/runs', [AutomationController::class, 'runs'])->middleware('permission:brand.view')->name('automation.runs');
            Route::get('automation/runs/{workflowRun}', [AutomationController::class, 'showRun'])->whereUuid('workflowRun')->middleware('permission:brand.view')->name('automation.runs.show');
            Route::post('automation/steps/{workflowStep}/approve', [AutomationController::class, 'approve'])->whereUuid('workflowStep')->middleware('permission:brand.view')->name('automation.steps.approve');
            Route::post('automation/steps/{workflowStep}/reject', [AutomationController::class, 'reject'])->whereUuid('workflowStep')->middleware('permission:brand.view')->name('automation.steps.reject');
            Route::post('automation/emergency-stop', [AutomationController::class, 'emergencyStop'])->middleware('permission:automation.manage')->name('automation.emergency-stop');
            Route::post('automation/accounts/{socialAccount}/pause', [AutomationController::class, 'pauseAccount'])->whereUuid('socialAccount')->middleware('permission:automation.manage')->name('automation.accounts.pause');
            Route::post('automation/workflows', [AutomationController::class, 'store'])->middleware('permission:automation.manage')->name('automation.workflows.store');
            Route::prefix('automation/workflows/{workflow}')->whereUuid('workflow')->group(function (): void {
                Route::get('/', [AutomationController::class, 'show'])->middleware('permission:brand.view')->name('automation.workflows.show');
                Route::patch('/', [AutomationController::class, 'update'])->middleware('permission:automation.manage')->name('automation.workflows.update');
                Route::delete('/', [AutomationController::class, 'destroy'])->middleware('permission:automation.manage')->name('automation.workflows.destroy');
                Route::post('activate', [AutomationController::class, 'activate'])->middleware('permission:automation.manage')->name('automation.workflows.activate');
                Route::post('pause', [AutomationController::class, 'pause'])->middleware('permission:automation.manage')->name('automation.workflows.pause');
                Route::post('run', [AutomationController::class, 'run'])->middleware('permission:automation.manage')->name('automation.workflows.run');
                Route::post('dry-run', [AutomationController::class, 'dryRun'])->middleware('permission:automation.manage')->name('automation.workflows.dry-run');
                Route::post('webhook-secret', [AutomationController::class, 'rotateWebhookSecret'])->middleware('permission:automation.manage')->name('automation.workflows.webhook-secret');
            });

            // Collaboration: comments with mentions, people to mention or assign.
            Route::get('people', [CollaborationController::class, 'people'])->middleware('permission:brand.view')->name('people');
            Route::get('content/{content}/comments', [CollaborationController::class, 'index'])->whereUuid('content')->middleware('permission:brand.view')->name('content.comments.index');
            Route::post('content/{content}/comments', [CollaborationController::class, 'store'])->whereUuid('content')->middleware('permission:brand.view')->name('content.comments.store');
            Route::patch('content/{content}/comments/{comment}', [CollaborationController::class, 'update'])->whereUuid(['content', 'comment'])->middleware('permission:brand.view')->name('content.comments.update');
            Route::delete('content/{content}/comments/{comment}', [CollaborationController::class, 'destroy'])->whereUuid(['content', 'comment'])->middleware('permission:brand.view')->name('content.comments.destroy');

            // Inbox: comments on connected accounts' posts, saved replies, and contributor draft-then-approve.
            Route::get('inbox/saved-replies', [InboxController::class, 'savedReplies'])->middleware('permission:inbox.moderate|inbox.draft_reply')->name('inbox.saved-replies.index');
            Route::post('inbox/saved-replies', [InboxController::class, 'storeSavedReply'])->middleware('permission:inbox.moderate')->name('inbox.saved-replies.store');
            Route::patch('inbox/saved-replies/{savedReply}', [InboxController::class, 'updateSavedReply'])->whereUuid('savedReply')->middleware('permission:inbox.moderate')->name('inbox.saved-replies.update');
            Route::delete('inbox/saved-replies/{savedReply}', [InboxController::class, 'destroySavedReply'])->whereUuid('savedReply')->middleware('permission:inbox.moderate')->name('inbox.saved-replies.destroy');
            Route::get('inbox', [InboxController::class, 'index'])->middleware('permission:inbox.moderate|inbox.draft_reply')->name('inbox.index');
            Route::get('inbox/sources', [InboxController::class, 'sources'])->middleware('permission:inbox.moderate|inbox.draft_reply')->name('inbox.sources');
            Route::prefix('inbox/{inboxConversation}')->whereUuid('inboxConversation')->group(function (): void {
                Route::get('/', [InboxController::class, 'show'])->middleware('permission:inbox.moderate|inbox.draft_reply')->name('inbox.show');
                Route::patch('/', [InboxController::class, 'update'])->middleware('permission:inbox.moderate')->name('inbox.update');
                Route::put('draft', [InboxController::class, 'saveDraft'])->middleware('permission:inbox.moderate|inbox.draft_reply')->name('inbox.draft');
                Route::post('submit-draft', [InboxController::class, 'submitDraft'])->middleware('permission:inbox.moderate|inbox.draft_reply')->name('inbox.submit-draft');
                Route::post('reply', [InboxController::class, 'send'])->middleware(['permission:inbox.moderate', 'throttle:inbox-replies'])->name('inbox.reply');
                Route::post('suggest', [InboxController::class, 'suggest'])->middleware(['permission:inbox.moderate', 'permission:content.create', 'throttle:ai-generations'])->name('inbox.suggest');
            });

            // Analytics: metric dictionary, account metrics, post performance, export and AI insights.
            Route::get('analytics/overview', [AnalyticsController::class, 'overview'])->middleware('permission:analytics.view')->name('analytics.overview');
            Route::get('analytics/content', [AnalyticsController::class, 'content'])->middleware('permission:analytics.view')->name('analytics.content');
            Route::get('analytics/export', [AnalyticsController::class, 'export'])->middleware(['permission:analytics.export', 'throttle:analytics-export'])->name('analytics.export');
            Route::post('analytics/insights', [AnalyticsController::class, 'insights'])->middleware(['permission:analytics.view', 'permission:content.create', 'throttle:ai-generations'])->name('analytics.insights');

            // Privacy: data access and erasure for personal data held about third parties
            // (Stage 12, GDPR). Owner/admin only; every erasure is audited. Records are scoped
            // to the workspace, so another tenant's record is simply not found.
            Route::prefix('privacy')->group(function (): void {
                Route::get('export', [PrivacyController::class, 'export'])->middleware(['permission:privacy.export', 'throttle:analytics-export'])->name('privacy.export');
                Route::delete('{type}/{record}', [PrivacyController::class, 'destroy'])
                    ->where('type', PersonalDataRegistry::slugsPattern())->whereUuid('record')
                    ->middleware(['permission:privacy.delete', 'throttle:60,1'])->name('privacy.records.destroy');
            });

            // AI studio: providers, generations, credits and bring-your-own keys.
            Route::get('ai/providers', [AiController::class, 'providers'])->middleware('permission:content.create')->name('ai.providers');
            Route::get('ai/generations', [AiController::class, 'index'])->middleware('permission:content.create')->name('ai.generations.index');
            Route::post('ai/generations', [AiController::class, 'store'])->middleware(['permission:content.create', 'throttle:ai-generations'])->name('ai.generations.store');
            Route::get('ai/generations/{aiGeneration}', [AiController::class, 'show'])->whereUuid('aiGeneration')->middleware('permission:content.create')->name('ai.generations.show');
            Route::get('ai/credits', [AiController::class, 'credits'])->middleware('permission:workspace.view')->name('ai.credits');
            Route::put('ai/credits/alert', [AiController::class, 'updateCreditAlert'])->middleware('permission:workspace.manage')->name('ai.credits.alert');
            Route::get('ai/image-providers', [AiController::class, 'imageProviders'])->middleware('permission:content.create')->name('ai.image-providers');
            Route::get('ai/images', [AiController::class, 'images'])->middleware('permission:content.create')->name('ai.images.index');
            Route::post('ai/images', [AiController::class, 'storeImage'])->middleware(['permission:content.create', 'throttle:ai-generations'])->name('ai.images.store');
            Route::get('ai/images/{aiImage}', [AiController::class, 'showImage'])->whereUuid('aiImage')->middleware('permission:content.create')->name('ai.images.show');
            Route::put('ai/keys/{provider}', [AiController::class, 'saveKey'])->where('provider', '[a-z_]{2,40}')->middleware(['permission:connection.manage', 'throttle:ai-keys'])->name('ai.keys.save');
            Route::post('ai/keys/{provider}/test', [AiController::class, 'testKey'])->where('provider', '[a-z_]{2,40}')->middleware(['permission:connection.manage', 'throttle:ai-keys'])->name('ai.keys.test');
            Route::delete('ai/keys/{provider}', [AiController::class, 'deleteKey'])->where('provider', '[a-z_]{2,40}')->middleware('permission:connection.manage')->name('ai.keys.delete');

            // Feed: sources, ranked feed, saves, feedback and discovery.
            Route::get('feed', [FeedController::class, 'index'])->middleware('permission:brand.view')->name('feed.index');
            Route::get('feed/preferences', [FeedController::class, 'preferences'])->middleware('permission:brand.view')->name('feed.preferences');
            Route::put('feed/preferences', [FeedController::class, 'updatePreferences'])->middleware('permission:brand.view')->name('feed.preferences.update');
            Route::post('feed/preferences/reset', [FeedController::class, 'resetPreferences'])->middleware('permission:brand.view')->name('feed.preferences.reset');
            Route::get('feed/views', [FeedController::class, 'views'])->middleware('permission:brand.view')->name('feed.views');
            Route::post('feed/views', [FeedController::class, 'storeView'])->middleware('permission:brand.view')->name('feed.views.store');
            Route::delete('feed/views/{feedView}', [FeedController::class, 'destroyView'])->whereUuid('feedView')->middleware('permission:brand.view')->name('feed.views.destroy');
            Route::prefix('feed/{feedItem}')->whereUuid('feedItem')->group(function (): void {
                Route::get('explanation', [FeedController::class, 'explanation'])->middleware('permission:brand.view')->name('feed.explanation');
                Route::post('save', [FeedController::class, 'save'])->middleware('permission:content.create')->name('feed.save');
                Route::delete('save', [FeedController::class, 'unsave'])->middleware('permission:content.create')->name('feed.unsave');
                Route::post('feedback', [FeedController::class, 'feedback'])->middleware('permission:brand.view')->name('feed.feedback');
                Route::delete('feedback/{type}', [FeedController::class, 'removeFeedback'])->middleware('permission:brand.view')->name('feed.feedback.remove');
            });
            Route::get('feed-sources', [FeedSourceController::class, 'index'])->middleware('permission:brand.view')->name('feed-sources.index');
            Route::post('feed-sources', [FeedSourceController::class, 'store'])->middleware(['permission:brand.manage', 'throttle:feed-sources'])->name('feed-sources.store');
            Route::patch('feed-sources/{feedSource}', [FeedSourceController::class, 'update'])->whereUuid('feedSource')->middleware('permission:brand.manage')->name('feed-sources.update');
            Route::delete('feed-sources/{feedSource}', [FeedSourceController::class, 'destroy'])->whereUuid('feedSource')->middleware('permission:brand.manage')->name('feed-sources.destroy');
            Route::post('feed-sources/{feedSource}/refresh', [FeedSourceController::class, 'refresh'])->whereUuid('feedSource')->middleware('permission:brand.manage')->name('feed-sources.refresh');
            Route::get('discover/topics', [DiscoverController::class, 'topics'])->middleware('permission:brand.view')->name('discover.topics');

            // Content: immutable versions, review, approval and publishing.
            Route::get('overview', [CalendarController::class, 'overview'])->middleware('permission:workspace.view')->name('overview');
            Route::get('calendar', [CalendarController::class, 'calendar'])->middleware('permission:brand.view')->name('calendar');
            Route::get('content', [ContentController::class, 'index'])->middleware('permission:brand.view')->name('content.index');
            Route::post('content', [ContentController::class, 'store'])->middleware('permission:content.create')->name('content.store');
            Route::prefix('content/{content}')->whereUuid('content')->group(function (): void {
                Route::get('/', [ContentController::class, 'show'])->middleware('permission:brand.view')->name('content.show');
                Route::delete('/', [ContentController::class, 'destroy'])->middleware('permission:content.delete')->name('content.destroy');
                Route::post('versions', [ContentController::class, 'saveVersion'])->middleware('permission:content.edit')->name('content.versions');
                Route::post('submit-review', [ContentController::class, 'submit'])->middleware('permission:content.edit')->name('content.submit');
                Route::post('approve', [ContentController::class, 'approve'])->middleware('permission:content.approve')->name('content.approve');
                Route::post('request-changes', [ContentController::class, 'requestChanges'])->middleware('permission:content.approve')->name('content.request-changes');
                Route::post('schedule', [ContentController::class, 'schedule'])->middleware('permission:content.publish')->name('content.schedule');
                Route::post('cancel-schedule', [ContentController::class, 'cancelSchedule'])->middleware('permission:content.publish')->name('content.cancel-schedule');
                Route::post('destinations/{destination}/retry', [ContentController::class, 'retry'])->whereUuid('destination')->middleware('permission:content.publish')->name('content.destinations.retry');
                Route::post('destinations/{destination}/check', [ContentController::class, 'check'])->whereUuid('destination')->middleware('permission:content.publish')->name('content.destinations.check');
            });

            // Social connections: OAuth authorization, accounts and capabilities.
            Route::get('integrations/providers', [ConnectionController::class, 'providers'])->middleware('permission:workspace.view')->name('integrations.providers');
            Route::post('integrations/{provider}/authorize', [ConnectionController::class, 'authorize'])
                ->where('provider', '[a-z_]{2,40}')->middleware(['permission:connection.manage', 'throttle:oauth-start'])->name('integrations.authorize');
            Route::get('connections', [ConnectionController::class, 'index'])->middleware('permission:workspace.view')->name('connections.index');
            Route::post('connections/{connection}/refresh', [ConnectionController::class, 'refresh'])
                ->whereUuid('connection')->middleware('permission:connection.manage')->name('connections.refresh');
            Route::delete('connections/{connection}', [ConnectionController::class, 'destroy'])
                ->whereUuid('connection')->middleware('permission:connection.manage')->name('connections.destroy');
            Route::get('social-accounts', [ConnectionController::class, 'accounts'])->middleware('permission:workspace.view')->name('social-accounts.index');
            Route::patch('social-accounts/{socialAccount}', [ConnectionController::class, 'updateAccount'])
                ->whereUuid('socialAccount')->middleware('permission:connection.manage')->name('social-accounts.update');

            // Brands: details plus a versioned profile (draft -> approved).
            Route::get('brands', [BrandController::class, 'index'])->middleware('permission:brand.view')->name('brands.index');
            Route::post('brands', [BrandController::class, 'store'])->middleware('permission:brand.manage')->name('brands.store');
            Route::prefix('brands/{brand}')->whereUuid('brand')->group(function (): void {
                Route::get('/', [BrandController::class, 'show'])->middleware('permission:brand.view')->name('brands.show');
                Route::patch('/', [BrandController::class, 'update'])->middleware('permission:brand.manage')->name('brands.update');
                Route::get('profile/versions', [BrandController::class, 'versions'])->middleware('permission:brand.view')->name('brands.versions');
                Route::put('profile/draft', [BrandController::class, 'saveDraft'])->middleware('permission:brand.manage')->name('brands.draft.save');
                Route::delete('profile/draft', [BrandController::class, 'discardDraft'])->middleware('permission:brand.manage')->name('brands.draft.discard');
                Route::post('profile/draft/approve', [BrandController::class, 'approveDraft'])->middleware('permission:brand.manage')->name('brands.draft.approve');
            });

            // Media library: presigned direct uploads, inspected before use.
            Route::get('media', [MediaController::class, 'index'])->middleware('permission:brand.view')->name('media.index');
            Route::post('media/uploads', [MediaController::class, 'startUpload'])->middleware(['permission:content.create', 'throttle:media-uploads'])->name('media.uploads');
            Route::prefix('media/{media}')->whereUuid('media')->group(function (): void {
                Route::get('/', [MediaController::class, 'show'])->middleware('permission:brand.view')->name('media.show');
                Route::patch('/', [MediaController::class, 'update'])->middleware('permission:content.edit')->name('media.update');
                Route::delete('/', [MediaController::class, 'destroy'])->middleware('permission:content.delete')->name('media.destroy');
                Route::post('complete', [MediaController::class, 'complete'])->middleware('permission:content.create')->name('media.complete');
            });
        });
});
