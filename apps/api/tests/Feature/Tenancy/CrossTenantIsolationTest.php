<?php

declare(strict_types=1);

use App\Modules\Advertising\Domain\AdvertisingAccount;
use App\Modules\Advertising\Domain\AdvertisingCampaign;
use App\Modules\Advertising\Domain\AdvertisingCampaignBrief;
use App\Modules\Advertising\Domain\AdvertisingCreative;
use App\Modules\Advertising\Domain\AdvertisingLead;
use App\Modules\Advertising\Domain\AdvertisingOptimizationRecommendation;
use App\Modules\Advertising\Domain\AdvertisingRule;
use App\Modules\Ai\Domain\AiImageJob;
use App\Modules\Ai\Domain\AiProviderKey;
use App\Modules\Audit\Application\AuditLog;
use App\Modules\Billing\Domain\CheckoutSession;
use App\Modules\Collaboration\Domain\WorkspaceTask;
use App\Modules\Crm\Domain\CrmCompany;
use App\Modules\Crm\Domain\CrmContact;
use App\Modules\Crm\Domain\CrmDeal;
use App\Modules\Crm\Domain\CrmPipeline;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Feed\Domain\FeedSavedView;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\Inbox\Domain\InboxSavedReply;
use App\Modules\LocalPresence\Domain\GbpLocation;
use App\Modules\LocalPresence\Domain\GbpReview;
use App\Modules\LocalPresence\Domain\ReviewRequestCampaign;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\SocialConnections\Application\SecretVault;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\InvitationService;
use App\Modules\Tenancy\Application\WorkspaceAccess;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Invitation;
use App\Modules\Ugc\Domain\UgcDeliverable;
use App\Modules\Website\Domain\WebsiteCollection;
use App\Modules\Website\Domain\WebsiteCollectionEntry;
use App\Modules\Website\Domain\WebsiteFormSubmission;
use App\Modules\Website\Domain\WebsitePage;
use App\Modules\Website\Domain\WebsiteTemplate;
use App\Modules\Website\Hosting\TxtResolver;
use App\Modules\WhatsApp\Domain\WaNumber;
use App\Modules\WhatsApp\Domain\WaSavedReply;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/*
| E02-08: Tenant A must not be able to enumerate, read, modify, export or delete Tenant B's
| records by guessing or substituting IDs. Every workspace-scoped endpoint is listed here; add
| new endpoints to the dataset when they are created.
*/

beforeEach(function (): void {
    Notification::fake();
    [$this->alice, $this->alpha] = orgOwner(name: 'Alpha');
    [$this->bob, $this->beta] = orgOwner(name: 'Beta');
    $this->betaMember = membershipOf($this->bob, $this->beta);
    $ctx = new WorkspaceContext($this->beta, $this->betaMember->load('roles.permissions'), $this->bob);
    $this->betaInvite = app(InvitationService::class)->invite($ctx, 'guest@example.com', 'editor');
    $this->alphaMember = membershipOf($this->alice, $this->alpha);
    $this->betaBrand = createBrand($this->actingAs($this->bob), $this->beta, 'Beta Brand')['id'];
    $this->betaMedia = MediaAsset::query()->forceCreate([
        'workspace_id' => $this->beta->id, 'storage_key' => 'beta/1', 'filename' => 'b.png',
        'declared_mime' => 'image/png', 'size_bytes' => 10, 'status' => 'ready',
    ])->id;
    connectTestNetwork($this, $this->bob, $this->beta);
    $this->betaConnection = connectionOf($this->beta)->id;
    $this->betaAccount = SocialAccount::query()->where('connection_id', $this->betaConnection)->firstOrFail()->id;
    $betaContent = $this->actingAs($this->bob)->postJson("/api/v1/workspaces/{$this->beta->id}/content", ['brand_id' => $this->betaBrand, 'title' => 'Beta post'])->assertCreated()->json('data');
    $this->betaContent = $betaContent['id'];
    $this->betaDestination = PublishingDestination::query()->forceCreate([
        'workspace_id' => $this->beta->id, 'content_item_id' => $this->betaContent, 'content_version_id' => $betaContent['current_version']['id'],
        'social_account_id' => $this->betaAccount, 'status' => 'failed', 'scheduled_at' => now(), 'timezone' => 'UTC', 'idempotency_key' => (string) Str::uuid7(),
    ])->id;
    fakeDns();
    Http::fake(['*' => Http::response('', 404)]);
    $this->betaSource = seedFeed($this->beta)->id;
    $this->betaItem = FeedItem::query()->where('feed_source_id', $this->betaSource)->firstOrFail()->id;
    enableOpenAiForTests();
    $betaBrandWithProfile = approvedBrand($this->actingAs($this->bob), $this->beta, 'Beta AI Brand');
    $this->betaGeneration = $this->postJson("/api/v1/workspaces/{$this->beta->id}/ai/generations", ['task_type' => 'copy', 'brand_id' => $betaBrandWithProfile, 'instructions' => 'Hello there', 'provider' => 'simulated', 'billing_mode' => 'auto'])->assertStatus(202)->json('data.id');
    $this->betaImageJob = AiImageJob::query()->create([
        'workspace_id' => $this->beta->id, 'brand_id' => $betaBrandWithProfile, 'user_id' => $this->bob->id,
        'provider_key' => 'simulated', 'model' => 'simulated-image-v1', 'billing_route' => 'managed',
        'prompt' => 'Minimal geometric brand banner', 'size' => '1024x1024', 'status' => AiImageJob::COMPLETED,
        'is_simulated' => true, 'idempotency_key' => (string) Str::uuid7(),
    ])->id;
    AiProviderKey::query()->create(['workspace_id' => $this->beta->id, 'provider_key' => 'openai', 'encrypted_key' => app(SecretVault::class)->encrypt('sk-beta-secret-1'), 'key_version' => 'v1', 'key_hint' => '…et-1']);
    $this->betaComment = $this->actingAs($this->bob)->postJson("/api/v1/workspaces/{$this->beta->id}/content/{$this->betaContent}/comments", ['body' => 'Beta comment'])->assertCreated()->json('data.id');
    $this->betaConversation = InboxConversation::query()->create(['workspace_id' => $this->beta->id, 'social_account_id' => $this->betaAccount, 'external_id' => 'beta-c1', 'author_name' => 'Beta fan', 'last_message_at' => now()])->id;
    $this->betaSavedReply = InboxSavedReply::query()->create(['workspace_id' => $this->beta->id, 'title' => 'Beta reply', 'body' => 'Thanks!'])->id;
    $this->betaTask = WorkspaceTask::query()->create(['workspace_id' => $this->beta->id, 'title' => 'Beta task'])->id;
    $this->betaCustomRole = $this->actingAs($this->bob)->postJson("/api/v1/workspaces/{$this->beta->id}/roles", ['name' => 'Beta role', 'permissions' => ['workspace.view']])->assertCreated()->json('data.key');
    $this->betaWorkflow = $this->postJson("/api/v1/workspaces/{$this->beta->id}/automation/workflows", ['name' => 'Beta flow', 'definition' => ['trigger' => ['type' => 'manual'], 'actions' => [['type' => 'notify']]]])->assertCreated()->json('data.id');
    $betaDry = $this->postJson("/api/v1/workspaces/{$this->beta->id}/automation/workflows/{$this->betaWorkflow}/dry-run")->assertOk()->json('data');
    $this->betaRun = $betaDry['id'];
    $this->betaStep = $betaDry['steps'][0]['id'];
    config(['features.whatsapp' => true, 'whatsapp.provider' => 'simulated']);
    $wa = "/api/v1/workspaces/{$this->beta->id}/whatsapp";
    $this->betaWaNumber = $this->actingAs($this->bob)->postJson("{$wa}/numbers", ['provider' => 'simulated', 'name' => 'Beta WA'])->assertCreated()->json('data.id');
    $this->betaWaContact = $this->postJson("{$wa}/contacts", ['wa_id' => '+447700900555', 'name' => 'Beta customer'])->assertCreated()->json('data.id');
    $this->betaWaConversation = $this->postJson("{$wa}/conversations", ['contact_id' => $this->betaWaContact, 'phone_number_id' => $this->betaWaNumber])->assertCreated()->json('data.id');
    $this->betaWaTemplate = $this->postJson("{$wa}/templates", ['account_id' => WaNumber::query()->findOrFail($this->betaWaNumber)->account_id, 'name' => 'beta_update', 'language' => 'en', 'category' => 'utility', 'body' => 'Hello'])->assertCreated()->json('data.id');
    $this->betaWaFlow = $this->postJson("{$wa}/flows", ['phone_number_id' => $this->betaWaNumber, 'name' => 'Beta flow', 'keywords' => ['hi'], 'steps' => [['type' => 'message', 'text' => 'Hello']]])->assertCreated()->json('data.id');
    $this->betaWaCampaign = $this->postJson("{$wa}/campaigns", ['name' => 'Beta campaign', 'phone_number_id' => $this->betaWaNumber, 'template_id' => $this->betaWaTemplate])->assertCreated()->json('data.id');
    $this->betaWaSavedReply = WaSavedReply::query()->create(['workspace_id' => $this->beta->id, 'title' => 'Beta WA reply', 'body' => 'Hello!'])->id;
    config(['features.website' => true, 'website.providers' => ['simulated', 'netlify']]);
    app()->instance(TxtResolver::class, new class implements TxtResolver
    {
        public function txt(string $name): array
        {
            return [];
        }
    });
    $web = "/api/v1/workspaces/{$this->beta->id}/websites";
    $this->betaSite = $this->actingAs($this->bob)->postJson($web, ['name' => 'Beta site', 'site_type' => 'business'])->assertCreated()->json('data.id');
    $this->postJson("{$web}/{$this->betaSite}/hosting", ['provider' => 'simulated'])->assertOk();
    $this->betaSiteForm = $this->postJson("{$web}/{$this->betaSite}/forms", ['name' => 'Contact', 'fields' => [['key' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true]]])->assertCreated()->json('data.id');
    $this->betaPage = $this->postJson("{$web}/{$this->betaSite}/pages", ['path' => '/', 'title' => 'Home', 'sections' => [['type' => 'hero', 'heading' => 'Beta']]])->assertCreated()->json('data.id');
    $this->postJson("{$web}/{$this->betaSite}/pages/{$this->betaPage}/review", ['decision' => 'approve'])->assertOk();
    $this->betaRevision = WebsitePage::query()->findOrFail($this->betaPage)->current_revision_id;
    $this->betaRedirect = $this->postJson("{$web}/{$this->betaSite}/redirects", ['from_path' => '/old', 'to' => '/'])->assertCreated()->json('data.id');
    $this->betaRelease = $this->postJson("{$web}/{$this->betaSite}/releases")->assertCreated()->json('data.id');
    $this->betaSubmission = WebsiteFormSubmission::query()->create(['workspace_id' => $this->beta->id, 'project_id' => $this->betaSite, 'form_id' => $this->betaSiteForm, 'data' => ['email' => 'visitor@example.com']])->id;
    $this->betaDomain = $this->postJson("{$web}/{$this->betaSite}/domains", ['hostname' => 'www.beta-site.example'])->assertCreated()->json('data.id');
    $this->betaSiteMilestone = $this->postJson("{$web}/{$this->betaSite}/milestones", ['title' => 'Launch'])->assertCreated()->json('data.id');
    config(['features.gbp' => true]);
    $lp = "/api/v1/workspaces/{$this->beta->id}/local-presence";
    $this->betaGbp = $this->postJson("{$lp}/connections", ['provider' => 'fixture', 'attestation' => true])->assertCreated()->json('data.id');
    $this->betaGbpLocation = GbpLocation::query()->where('connection_id', $this->betaGbp)->where('verified', true)->orderBy('title')->firstOrFail()->id;
    $this->patchJson("{$lp}/locations/{$this->betaGbpLocation}", ['managed' => true])->assertOk();
    $this->betaGbpReview = GbpReview::query()->where('location_id', $this->betaGbpLocation)->firstOrFail()->id;
    $this->betaGbpReply = $this->postJson("{$lp}/reviews/{$this->betaGbpReview}/drafts", ['text' => 'Thank you for visiting.'])->assertOk()->json('data.id');
    $this->betaGbpChange = $this->postJson("{$lp}/locations/{$this->betaGbpLocation}/changes", ['changes' => ['hours' => 'Daily 07:00–15:00']])->assertCreated()->json('data.id');
    config(['features.growth' => true]);
    $gr = "/api/v1/workspaces/{$this->beta->id}/growth";
    $this->betaPlan = $this->postJson("{$gr}/plans", ['name' => 'Beta plan'])->assertCreated()->json('data.id');
    $this->betaPlanItem = $this->postJson("{$gr}/plans/{$this->betaPlan}/items", ['service' => 'website', 'ref_id' => $this->betaSite])->assertCreated()->json('data.items.0.id');
    $this->betaWebTemplate = WebsiteTemplate::query()->create(['workspace_id' => $this->beta->id, 'name' => 'Beta template', 'kind' => 'page', 'sections' => [['type' => 'hero', 'heading' => 'Hi']]])->id;
    $this->betaWebCollection = WebsiteCollection::query()->create(['workspace_id' => $this->beta->id, 'project_id' => $this->betaSite, 'name' => 'Blog', 'slug' => 'blog'])->id;
    $this->betaWebEntry = WebsiteCollectionEntry::query()->create(['workspace_id' => $this->beta->id, 'project_id' => $this->betaSite, 'collection_id' => $this->betaWebCollection, 'slug' => 'first', 'title' => 'First', 'body' => 'Body'])->id;
    $this->betaReviewCampaign = ReviewRequestCampaign::query()->create(['workspace_id' => $this->beta->id, 'location_id' => $this->betaGbpLocation, 'name' => 'Beta ask', 'message' => 'Please share an honest review.', 'review_url' => 'https://g.page/r/beta'])->id;
    config(['features.crm' => true]);
    config(['features.advertising' => true]);
    $this->betaAdAccount = AdvertisingAccount::query()->create(['workspace_id' => $this->beta->id, 'provider' => 'meta', 'external_account_id' => 'act_beta_iso', 'name' => 'Beta Meta Account', 'currency' => 'USD', 'timezone' => 'UTC', 'status' => 'active', 'health' => 'healthy'])->id;
    $this->betaAdCampaign = AdvertisingCampaign::query()->create(['workspace_id' => $this->beta->id, 'account_id' => $this->betaAdAccount, 'provider' => 'meta', 'name' => 'Beta Campaign', 'campaign_type' => 'META_AUCTION', 'objective' => 'OUTCOME_TRAFFIC', 'status' => 'paused', 'currency' => 'USD'])->id;
    $this->betaAdBrief = AdvertisingCampaignBrief::query()->create(['workspace_id' => $this->beta->id, 'name' => 'Beta Brief', 'objective' => 'LEADS', 'overall_status' => 'draft'])->id;
    $this->betaAdCreative = AdvertisingCreative::query()->create(['workspace_id' => $this->beta->id, 'provider' => 'meta', 'origin' => 'independent_dark_ad', 'format' => 'image', 'headline' => 'Beta Headline', 'validation_status' => 'valid'])->id;
    $this->betaAdLead = AdvertisingLead::query()->create(['workspace_id' => $this->beta->id, 'provider' => 'meta', 'external_lead_id' => 'lead_beta_iso', 'full_name' => 'Beta Lead', 'status' => 'new', 'submitted_at' => now()])->id;
    $this->betaAdRule = AdvertisingRule::query()->create(['workspace_id' => $this->beta->id, 'name' => 'Beta Rule', 'scope' => 'workspace', 'trigger' => 'spend_threshold', 'action' => 'notify', 'dry_run' => true, 'enabled' => true, 'requires_approval' => false])->id;
    $this->betaAdRec = AdvertisingOptimizationRecommendation::query()->create(['workspace_id' => $this->beta->id, 'provider' => 'meta', 'action_type' => 'flag_anomaly', 'title' => 'Beta Rec', 'evidence' => 'Spend spike', 'confidence' => 'medium', 'risk' => 'low', 'status' => 'pending'])->id;
    $this->betaCrmCompany = CrmCompany::query()->create(['workspace_id' => $this->beta->id, 'name' => 'Beta Corp'])->id;
    $this->betaCrmContact = CrmContact::query()->create(['workspace_id' => $this->beta->id, 'full_name' => 'Beta Lead', 'email_normalized' => 'lead@beta.example'])->id;
    $this->betaCrmPipeline = CrmPipeline::query()->create(['workspace_id' => $this->beta->id, 'name' => 'Sales', 'is_default' => true, 'stages' => [['key' => 'lead', 'label' => 'Lead'], ['key' => 'won', 'label' => 'Won', 'won' => true]]])->id;
    $this->betaCrmDeal = CrmDeal::query()->create(['workspace_id' => $this->beta->id, 'pipeline_id' => $this->betaCrmPipeline, 'contact_id' => $this->betaCrmContact, 'title' => 'Beta Deal', 'stage_key' => 'lead', 'amount_minor' => 50000, 'currency' => 'BDT'])->id;
    config(['features.ugc' => true]);
    $ugc = "/api/v1/workspaces/{$this->beta->id}/ugc";
    $this->betaCreator = $this->actingAs($this->bob)->postJson("{$ugc}/creators", ['name' => 'Bob as creator', 'email' => $this->bob->email])->assertCreated()->json('data.id');
    $this->betaCampaign = $this->postJson("{$ugc}/campaigns", ugcBrief($this->betaBrand))->assertCreated()->json('data.id');
    $this->postJson("{$ugc}/campaigns/{$this->betaCampaign}/open")->assertOk();
    $this->betaParticipant = $this->postJson("{$ugc}/campaigns/{$this->betaCampaign}/participants", ['creator_id' => $this->betaCreator])->assertCreated()->json('data.id');
    $this->betaGrant = $this->postJson("{$ugc}/campaigns/{$this->betaCampaign}/licences", ['creator_id' => $this->betaCreator, 'channels' => ['test_network'], 'territories' => ['worldwide'], 'starts_on' => now()->toDateString(), 'ends_on' => now()->addYear()->toDateString()])->assertCreated()->json('data.id');
    $this->betaMilestone = $this->postJson("{$ugc}/campaigns/{$this->betaCampaign}/milestones", ['creator_id' => $this->betaCreator, 'label' => 'Fee', 'amount' => 100])->assertCreated()->json('data.id');
    $this->betaFile = MediaAsset::query()->forceCreate(['workspace_id' => $this->beta->id, 'storage_key' => 'beta/ugc', 'filename' => 'u.png', 'declared_mime' => 'image/png', 'size_bytes' => 10, 'status' => 'ready', 'origin' => 'ugc', 'uploaded_by' => $this->bob->id])->id;
    $this->betaDeliverable = UgcDeliverable::query()->create(['workspace_id' => $this->beta->id, 'campaign_id' => $this->betaCampaign, 'creator_id' => $this->betaCreator, 'title' => 'Beta take', 'content_class' => 'authentic'])->id;
    subscribe($this->beta, 'agency');
    $this->betaClient = $this->postJson("/api/v1/workspaces/{$this->beta->id}/clients", ['name' => 'Beta client', 'limits' => ['seats' => 2, 'brands' => 1, 'social_accounts' => 1, 'monthly_ai_credits' => 100]])->assertCreated()->json('data.id');
    $this->betaCheckout = CheckoutSession::query()->create(['workspace_id' => $this->beta->id, 'gateway' => 'simulated', 'gateway_session_id' => 'sim_cs_beta', 'kind' => 'credits', 'pack_key' => 'credits-10k'])->id;
    $this->betaView = FeedSavedView::query()->create(['workspace_id' => $this->beta->id, 'user_id' => $this->bob->id, 'name' => 'Beta view', 'filters' => []])->id;
});

dataset('workspace endpoints', [
    'show workspace' => ['GET', '/workspaces/{w}'],
    'update workspace' => ['PATCH', '/workspaces/{w}'],
    'list members' => ['GET', '/workspaces/{w}/members'],
    'change member roles' => ['PATCH', '/workspaces/{w}/members/{m}'],
    'remove member' => ['DELETE', '/workspaces/{w}/members/{m}'],
    'list invitations' => ['GET', '/workspaces/{w}/invitations'],
    'create invitation' => ['POST', '/workspaces/{w}/invitations'],
    'revoke invitation' => ['DELETE', '/workspaces/{w}/invitations/{i}'],
    'list roles' => ['GET', '/workspaces/{w}/roles'],
    'create role' => ['POST', '/workspaces/{w}/roles'],
    'update role' => ['PATCH', '/workspaces/{w}/roles/{rk}'],
    'delete role' => ['DELETE', '/workspaces/{w}/roles/{rk}'],
    'list tasks' => ['GET', '/workspaces/{w}/tasks'],
    'create task' => ['POST', '/workspaces/{w}/tasks'],
    'update task' => ['PATCH', '/workspaces/{w}/tasks/{tk}'],
    'delete task' => ['DELETE', '/workspaces/{w}/tasks/{tk}'],
    'list audit events' => ['GET', '/workspaces/{w}/audit-events'],
    'export personal data' => ['GET', '/workspaces/{w}/privacy/export'],
    'erase whatsapp contact' => ['DELETE', '/workspaces/{w}/privacy/whatsapp-contacts/{B}'],
    'erase website submission' => ['DELETE', '/workspaces/{w}/privacy/website-form-submissions/{M}'],
    'erase ugc creator' => ['DELETE', '/workspaces/{w}/privacy/ugc-creators/{e}'],
    'erase gbp review' => ['DELETE', '/workspaces/{w}/privacy/gbp-reviews/{S}'],
    'list brands' => ['GET', '/workspaces/{w}/brands'],
    'create brand' => ['POST', '/workspaces/{w}/brands'],
    'show brand' => ['GET', '/workspaces/{w}/brands/{b}'],
    'update brand' => ['PATCH', '/workspaces/{w}/brands/{b}'],
    'list profile versions' => ['GET', '/workspaces/{w}/brands/{b}/profile/versions'],
    'save profile draft' => ['PUT', '/workspaces/{w}/brands/{b}/profile/draft'],
    'discard profile draft' => ['DELETE', '/workspaces/{w}/brands/{b}/profile/draft'],
    'approve profile draft' => ['POST', '/workspaces/{w}/brands/{b}/profile/draft/approve'],
    'list media' => ['GET', '/workspaces/{w}/media'],
    'start media upload' => ['POST', '/workspaces/{w}/media/uploads'],
    'show media' => ['GET', '/workspaces/{w}/media/{a}'],
    'update media' => ['PATCH', '/workspaces/{w}/media/{a}'],
    'delete media' => ['DELETE', '/workspaces/{w}/media/{a}'],
    'complete media upload' => ['POST', '/workspaces/{w}/media/{a}/complete'],
    'list providers' => ['GET', '/workspaces/{w}/integrations/providers'],
    'overview' => ['GET', '/workspaces/{w}/overview'],
    'automation catalog' => ['GET', '/workspaces/{w}/automation/catalog'],
    'automation overview' => ['GET', '/workspaces/{w}/automation'],
    'automation approvals' => ['GET', '/workspaces/{w}/automation/approvals'],
    'automation runs' => ['GET', '/workspaces/{w}/automation/runs'],
    'automation run' => ['GET', '/workspaces/{w}/automation/runs/{z}'],
    'approve step' => ['POST', '/workspaces/{w}/automation/steps/{q}/approve'],
    'reject step' => ['POST', '/workspaces/{w}/automation/steps/{q}/reject'],
    'emergency stop' => ['POST', '/workspaces/{w}/automation/emergency-stop'],
    'pause account automation' => ['POST', '/workspaces/{w}/automation/accounts/{s}/pause'],
    'create workflow' => ['POST', '/workspaces/{w}/automation/workflows'],
    'show workflow' => ['GET', '/workspaces/{w}/automation/workflows/{y}'],
    'update workflow' => ['PATCH', '/workspaces/{w}/automation/workflows/{y}'],
    'delete workflow' => ['DELETE', '/workspaces/{w}/automation/workflows/{y}'],
    'activate workflow' => ['POST', '/workspaces/{w}/automation/workflows/{y}/activate'],
    'pause workflow' => ['POST', '/workspaces/{w}/automation/workflows/{y}/pause'],
    'run workflow' => ['POST', '/workspaces/{w}/automation/workflows/{y}/run'],
    'dry-run workflow' => ['POST', '/workspaces/{w}/automation/workflows/{y}/dry-run'],
    'people' => ['GET', '/workspaces/{w}/people'],
    'list comments' => ['GET', '/workspaces/{w}/content/{n}/comments'],
    'add comment' => ['POST', '/workspaces/{w}/content/{n}/comments'],
    'resolve comment' => ['PATCH', '/workspaces/{w}/content/{n}/comments/{k}'],
    'delete comment' => ['DELETE', '/workspaces/{w}/content/{n}/comments/{k}'],
    'inbox' => ['GET', '/workspaces/{w}/inbox'],
    'inbox sources' => ['GET', '/workspaces/{w}/inbox/sources'],
    'show conversation' => ['GET', '/workspaces/{w}/inbox/{x}'],
    'update conversation' => ['PATCH', '/workspaces/{w}/inbox/{x}'],
    'save reply draft' => ['PUT', '/workspaces/{w}/inbox/{x}/draft'],
    'send reply' => ['POST', '/workspaces/{w}/inbox/{x}/reply'],
    'suggest reply' => ['POST', '/workspaces/{w}/inbox/{x}/suggest'],
    'analytics overview' => ['GET', '/workspaces/{w}/analytics/overview'],
    'analytics content' => ['GET', '/workspaces/{w}/analytics/content'],
    'inbox list saved replies' => ['GET', '/workspaces/{w}/inbox/saved-replies'],
    'inbox create saved reply' => ['POST', '/workspaces/{w}/inbox/saved-replies'],
    'inbox update saved reply' => ['PATCH', '/workspaces/{w}/inbox/saved-replies/{sr}'],
    'inbox delete saved reply' => ['DELETE', '/workspaces/{w}/inbox/saved-replies/{sr}'],
    'inbox submit draft' => ['POST', '/workspaces/{w}/inbox/{x}/submit-draft'],
    'analytics insights' => ['POST', '/workspaces/{w}/analytics/insights'],
    'automation webhook secret' => ['POST', '/workspaces/{w}/automation/workflows/{y}/webhook-secret'],
    'analytics export' => ['GET', '/workspaces/{w}/analytics/export'],
    'ai providers' => ['GET', '/workspaces/{w}/ai/providers'],
    'list ai generations' => ['GET', '/workspaces/{w}/ai/generations'],
    'create ai generation' => ['POST', '/workspaces/{w}/ai/generations'],
    'show ai generation' => ['GET', '/workspaces/{w}/ai/generations/{g}'],
    'ai credits' => ['GET', '/workspaces/{w}/ai/credits'],
    'ai credit alert' => ['PUT', '/workspaces/{w}/ai/credits/alert'],
    'ai image providers' => ['GET', '/workspaces/{w}/ai/image-providers'],
    'list ai images' => ['GET', '/workspaces/{w}/ai/images'],
    'create ai image' => ['POST', '/workspaces/{w}/ai/images'],
    'show ai image' => ['GET', '/workspaces/{w}/ai/images/{img}'],
    'save ai key' => ['PUT', '/workspaces/{w}/ai/keys/openai'],
    'test ai key' => ['POST', '/workspaces/{w}/ai/keys/openai/test'],
    'delete ai key' => ['DELETE', '/workspaces/{w}/ai/keys/openai'],
    'feed' => ['GET', '/workspaces/{w}/feed'],
    'feed preferences' => ['GET', '/workspaces/{w}/feed/preferences'],
    'update feed preferences' => ['PUT', '/workspaces/{w}/feed/preferences'],
    'reset feed preferences' => ['POST', '/workspaces/{w}/feed/preferences/reset'],
    'list feed views' => ['GET', '/workspaces/{w}/feed/views'],
    'create feed view' => ['POST', '/workspaces/{w}/feed/views'],
    'delete feed view' => ['DELETE', '/workspaces/{w}/feed/views/{v}'],
    'explain feed item' => ['GET', '/workspaces/{w}/feed/{f}/explanation'],
    'save feed item' => ['POST', '/workspaces/{w}/feed/{f}/save'],
    'unsave feed item' => ['DELETE', '/workspaces/{w}/feed/{f}/save'],
    'feed feedback' => ['POST', '/workspaces/{w}/feed/{f}/feedback'],
    'remove feed feedback' => ['DELETE', '/workspaces/{w}/feed/{f}/feedback/hide'],
    'list feed sources' => ['GET', '/workspaces/{w}/feed-sources'],
    'add feed source' => ['POST', '/workspaces/{w}/feed-sources'],
    'update feed source' => ['PATCH', '/workspaces/{w}/feed-sources/{r}'],
    'delete feed source' => ['DELETE', '/workspaces/{w}/feed-sources/{r}'],
    'refresh feed source' => ['POST', '/workspaces/{w}/feed-sources/{r}/refresh'],
    'discover topics' => ['GET', '/workspaces/{w}/discover/topics'],
    'calendar' => ['GET', '/workspaces/{w}/calendar?from=2026-01-01T00:00:00Z&to=2026-01-10T00:00:00Z'],
    'list content' => ['GET', '/workspaces/{w}/content'],
    'create content' => ['POST', '/workspaces/{w}/content'],
    'show content' => ['GET', '/workspaces/{w}/content/{n}'],
    'delete content' => ['DELETE', '/workspaces/{w}/content/{n}'],
    'save content version' => ['POST', '/workspaces/{w}/content/{n}/versions'],
    'submit content' => ['POST', '/workspaces/{w}/content/{n}/submit-review'],
    'approve content' => ['POST', '/workspaces/{w}/content/{n}/approve'],
    'request content changes' => ['POST', '/workspaces/{w}/content/{n}/request-changes'],
    'schedule content' => ['POST', '/workspaces/{w}/content/{n}/schedule'],
    'cancel content schedule' => ['POST', '/workspaces/{w}/content/{n}/cancel-schedule'],
    'retry destination' => ['POST', '/workspaces/{w}/content/{n}/destinations/{d}/retry'],
    'check destination' => ['POST', '/workspaces/{w}/content/{n}/destinations/{d}/check'],
    'start authorization' => ['POST', '/workspaces/{w}/integrations/test_network/authorize'],
    'list connections' => ['GET', '/workspaces/{w}/connections'],
    'refresh connection' => ['POST', '/workspaces/{w}/connections/{c}/refresh'],
    'disconnect' => ['DELETE', '/workspaces/{w}/connections/{c}'],
    'list social accounts' => ['GET', '/workspaces/{w}/social-accounts'],
    'wa notes list' => ['GET', '/workspaces/{w}/whatsapp/conversations/{C}/notes'],
    'wa note create' => ['POST', '/workspaces/{w}/whatsapp/conversations/{C}/notes'],
    'wa suggest' => ['POST', '/workspaces/{w}/whatsapp/conversations/{C}/suggest'],
    'wa saved replies list' => ['GET', '/workspaces/{w}/whatsapp/saved-replies'],
    'wa saved reply create' => ['POST', '/workspaces/{w}/whatsapp/saved-replies'],
    'wa saved reply delete' => ['DELETE', '/workspaces/{w}/whatsapp/saved-replies/{wsr}'],
    'ugc rights expiring' => ['GET', '/workspaces/{w}/ugc/rights/expiring'],
    'ugc library videos' => ['GET', '/workspaces/{w}/ugc/library/videos'],
    'ugc deliverable usage' => ['GET', '/workspaces/{w}/ugc/deliverables/{u}/usage'],
    'whatsapp overview' => ['GET', '/workspaces/{w}/whatsapp'],
    'whatsapp templates' => ['GET', '/workspaces/{w}/whatsapp/templates'],
    'whatsapp conversations' => ['GET', '/workspaces/{w}/whatsapp/conversations'],
    'start whatsapp conversation' => ['POST', '/workspaces/{w}/whatsapp/conversations'],
    'show whatsapp conversation' => ['GET', '/workspaces/{w}/whatsapp/conversations/{C}'],
    'update whatsapp conversation' => ['PATCH', '/workspaces/{w}/whatsapp/conversations/{C}'],
    'send whatsapp message' => ['POST', '/workspaces/{w}/whatsapp/conversations/{C}/messages'],
    'whatsapp contacts' => ['GET', '/workspaces/{w}/whatsapp/contacts'],
    'add whatsapp contact' => ['POST', '/workspaces/{w}/whatsapp/contacts'],
    'show whatsapp contact' => ['GET', '/workspaces/{w}/whatsapp/contacts/{B}'],
    'update whatsapp contact' => ['PATCH', '/workspaces/{w}/whatsapp/contacts/{B}'],
    'record whatsapp consent' => ['POST', '/workspaces/{w}/whatsapp/contacts/{B}/consent'],
    'whatsapp suppression' => ['POST', '/workspaces/{w}/whatsapp/contacts/{B}/suppression'],
    'connect whatsapp number' => ['POST', '/workspaces/{w}/whatsapp/numbers'],
    'disconnect whatsapp number' => ['DELETE', '/workspaces/{w}/whatsapp/numbers/{A}'],
    'create whatsapp template' => ['POST', '/workspaces/{w}/whatsapp/templates'],
    'show whatsapp template' => ['GET', '/workspaces/{w}/whatsapp/templates/{D}'],
    'update whatsapp template' => ['PATCH', '/workspaces/{w}/whatsapp/templates/{D}'],
    'submit whatsapp template' => ['POST', '/workspaces/{w}/whatsapp/templates/{D}/submit'],
    'whatsapp flows' => ['GET', '/workspaces/{w}/whatsapp/flows'],
    'create whatsapp flow' => ['POST', '/workspaces/{w}/whatsapp/flows'],
    'update whatsapp flow' => ['PATCH', '/workspaces/{w}/whatsapp/flows/{F}'],
    'whatsapp flow status' => ['POST', '/workspaces/{w}/whatsapp/flows/{F}/status'],
    'whatsapp campaigns' => ['GET', '/workspaces/{w}/whatsapp/campaigns'],
    'create whatsapp campaign' => ['POST', '/workspaces/{w}/whatsapp/campaigns'],
    'show whatsapp campaign' => ['GET', '/workspaces/{w}/whatsapp/campaigns/{G}'],
    'launch whatsapp campaign' => ['POST', '/workspaces/{w}/whatsapp/campaigns/{G}/launch'],
    'test whatsapp campaign' => ['POST', '/workspaces/{w}/whatsapp/campaigns/{G}/test'],
    'simulate whatsapp inbound' => ['POST', '/workspaces/{w}/whatsapp/simulated/inbound'],
    'websites' => ['GET', '/workspaces/{w}/websites'],
    'create website' => ['POST', '/workspaces/{w}/websites'],
    'show website' => ['GET', '/workspaces/{w}/websites/{H}'],
    'update website' => ['PATCH', '/workspaces/{w}/websites/{H}'],
    'delete website' => ['DELETE', '/workspaces/{w}/websites/{H}'],
    'website plan' => ['POST', '/workspaces/{w}/websites/{H}/plan'],
    'show website page' => ['GET', '/workspaces/{w}/websites/{H}/pages/{I}'],
    'preview website page' => ['GET', '/workspaces/{w}/websites/{H}/pages/{I}/preview'],
    'website inspection' => ['GET', '/workspaces/{w}/websites/{H}/inspection'],
    'website releases' => ['GET', '/workspaces/{w}/websites/{H}/releases'],
    'create website page' => ['POST', '/workspaces/{w}/websites/{H}/pages'],
    'reorder website pages' => ['POST', '/workspaces/{w}/websites/{H}/pages/order'],
    'update website page' => ['PATCH', '/workspaces/{w}/websites/{H}/pages/{I}'],
    'delete website page' => ['DELETE', '/workspaces/{w}/websites/{H}/pages/{I}'],
    'submit website page' => ['POST', '/workspaces/{w}/websites/{H}/pages/{I}/submit'],
    'restore website revision' => ['POST', '/workspaces/{w}/websites/{H}/pages/{I}/revisions/{J}/restore'],
    'review website page' => ['POST', '/workspaces/{w}/websites/{H}/pages/{I}/review'],
    'create website redirect' => ['POST', '/workspaces/{w}/websites/{H}/redirects'],
    'update website redirect' => ['PATCH', '/workspaces/{w}/websites/{H}/redirects/{K}'],
    'delete website redirect' => ['DELETE', '/workspaces/{w}/websites/{H}/redirects/{K}'],
    'create website form' => ['POST', '/workspaces/{w}/websites/{H}/forms'],
    'update website form' => ['PATCH', '/workspaces/{w}/websites/{H}/forms/{L}'],
    'delete website form' => ['DELETE', '/workspaces/{w}/websites/{H}/forms/{L}'],
    'website submissions' => ['GET', '/workspaces/{w}/websites/{H}/forms/{L}/submissions'],
    'export website submissions' => ['GET', '/workspaces/{w}/websites/{H}/forms/{L}/submissions/export'],
    'update website submission' => ['PATCH', '/workspaces/{w}/websites/{H}/submissions/{M}'],
    'delete website submission' => ['DELETE', '/workspaces/{w}/websites/{H}/submissions/{M}'],
    'create website milestone' => ['POST', '/workspaces/{w}/websites/{H}/milestones'],
    'update website milestone' => ['PATCH', '/workspaces/{w}/websites/{H}/milestones/{P}'],
    'delete website milestone' => ['DELETE', '/workspaces/{w}/websites/{H}/milestones/{P}'],
    'add website domain' => ['POST', '/workspaces/{w}/websites/{H}/domains'],
    'verify website domain' => ['POST', '/workspaces/{w}/websites/{H}/domains/{N}/verify'],
    'website domain token' => ['POST', '/workspaces/{w}/websites/{H}/domains/{N}/token'],
    'remove website domain' => ['DELETE', '/workspaces/{w}/websites/{H}/domains/{N}'],
    'publish website release' => ['POST', '/workspaces/{w}/websites/{H}/releases'],
    'roll back website release' => ['POST', '/workspaces/{w}/websites/{H}/releases/{O}/rollback'],
    'website health' => ['POST', '/workspaces/{w}/websites/{H}/health'],
    'connect website hosting' => ['POST', '/workspaces/{w}/websites/{H}/hosting'],
    'website templates list' => ['GET', '/workspaces/{w}/websites/templates'],
    'website templates create' => ['POST', '/workspaces/{w}/websites/templates'],
    'website templates delete' => ['DELETE', '/workspaces/{w}/websites/templates/{wt}'],
    'website page from template' => ['POST', '/workspaces/{w}/websites/{H}/pages/from-template'],
    'website collections list' => ['GET', '/workspaces/{w}/websites/{H}/collections'],
    'website collections create' => ['POST', '/workspaces/{w}/websites/{H}/collections'],
    'website collections update' => ['PATCH', '/workspaces/{w}/websites/{H}/collections/{wc}'],
    'website collections delete' => ['DELETE', '/workspaces/{w}/websites/{H}/collections/{wc}'],
    'website entries list' => ['GET', '/workspaces/{w}/websites/{H}/collections/{wc}/entries'],
    'website entries create' => ['POST', '/workspaces/{w}/websites/{H}/collections/{wc}/entries'],
    'website entries update' => ['PATCH', '/workspaces/{w}/websites/{H}/collections/{wc}/entries/{we}'],
    'website entries delete' => ['DELETE', '/workspaces/{w}/websites/{H}/collections/{wc}/entries/{we}'],
    'website analytics' => ['GET', '/workspaces/{w}/websites/{H}/analytics'],
    'website export' => ['GET', '/workspaces/{w}/websites/{H}/export'],
    'local presence overview' => ['GET', '/workspaces/{w}/local-presence'],
    'show business location' => ['GET', '/workspaces/{w}/local-presence/locations/{R}'],
    'business reviews' => ['GET', '/workspaces/{w}/local-presence/reviews'],
    'show business review' => ['GET', '/workspaces/{w}/local-presence/reviews/{S}'],
    'update business review' => ['PATCH', '/workspaces/{w}/local-presence/reviews/{S}'],
    'review campaigns list' => ['GET', '/workspaces/{w}/local-presence/campaigns'],
    'review campaigns create' => ['POST', '/workspaces/{w}/local-presence/campaigns'],
    'review campaigns update' => ['PATCH', '/workspaces/{w}/local-presence/campaigns/{rc}'],
    'review campaigns delete' => ['DELETE', '/workspaces/{w}/local-presence/campaigns/{rc}'],
    'sync business profile' => ['POST', '/workspaces/{w}/local-presence/connections/{Q}/sync'],
    'update business location' => ['PATCH', '/workspaces/{w}/local-presence/locations/{R}'],
    'draft profile change' => ['POST', '/workspaces/{w}/local-presence/locations/{R}/changes'],
    'submit profile change' => ['POST', '/workspaces/{w}/local-presence/changes/{U}/submit'],
    'discard profile change' => ['DELETE', '/workspaces/{w}/local-presence/changes/{U}'],
    'fixture review' => ['POST', '/workspaces/{w}/local-presence/fixture/reviews'],
    'draft review reply' => ['POST', '/workspaces/{w}/local-presence/reviews/{S}/drafts'],
    'approve review reply' => ['POST', '/workspaces/{w}/local-presence/replies/{T}/approve'],
    'send review reply' => ['POST', '/workspaces/{w}/local-presence/replies/{T}/send'],
    'delete review reply' => ['DELETE', '/workspaces/{w}/local-presence/reviews/{S}/reply'],
    'connect business profile' => ['POST', '/workspaces/{w}/local-presence/connections'],
    'disconnect business profile' => ['DELETE', '/workspaces/{w}/local-presence/connections/{Q}'],
    'growth map' => ['GET', '/workspaces/{w}/growth/map'],
    'growth plans' => ['GET', '/workspaces/{w}/growth/plans'],
    'show growth plan' => ['GET', '/workspaces/{w}/growth/plans/{V}'],
    'growth assets' => ['GET', '/workspaces/{w}/growth/assets'],
    'growth activity' => ['GET', '/workspaces/{w}/growth/activity'],
    'growth metrics' => ['GET', '/workspaces/{w}/growth/metrics'],
    'growth usage' => ['GET', '/workspaces/{w}/growth/usage'],
    'growth costs' => ['GET', '/workspaces/{w}/growth/costs'],
    'crm contacts list' => ['GET', '/workspaces/{w}/crm/contacts'],
    'crm contacts create' => ['POST', '/workspaces/{w}/crm/contacts'],
    'crm contacts export' => ['GET', '/workspaces/{w}/crm/contacts/export'],
    'crm contact show' => ['GET', '/workspaces/{w}/crm/contacts/{cc}'],
    'crm contact update' => ['PATCH', '/workspaces/{w}/crm/contacts/{cc}'],
    'crm contact delete' => ['DELETE', '/workspaces/{w}/crm/contacts/{cc}'],
    'crm contact merge' => ['POST', '/workspaces/{w}/crm/contacts/{cc}/merge'],
    'crm contact timeline' => ['POST', '/workspaces/{w}/crm/contacts/{cc}/timeline'],
    'crm contact ai brief' => ['POST', '/workspaces/{w}/crm/contacts/{cc}/ai-brief'],
    'crm companies list' => ['GET', '/workspaces/{w}/crm/companies'],
    'crm companies create' => ['POST', '/workspaces/{w}/crm/companies'],
    'crm company update' => ['PATCH', '/workspaces/{w}/crm/companies/{cco}'],
    'crm company delete' => ['DELETE', '/workspaces/{w}/crm/companies/{cco}'],
    'crm pipelines list' => ['GET', '/workspaces/{w}/crm/pipelines'],
    'crm pipelines create' => ['POST', '/workspaces/{w}/crm/pipelines'],
    'crm deals list' => ['GET', '/workspaces/{w}/crm/deals'],
    'crm deals create' => ['POST', '/workspaces/{w}/crm/deals'],
    'crm deal update' => ['PATCH', '/workspaces/{w}/crm/deals/{cd}'],
    'crm deal delete' => ['DELETE', '/workspaces/{w}/crm/deals/{cd}'],
    'erase crm contact' => ['DELETE', '/workspaces/{w}/privacy/crm-contacts/{cc}'],
    'advertising providers' => ['GET', '/workspaces/{w}/advertising/providers'],
    'advertising accounts list' => ['GET', '/workspaces/{w}/advertising/accounts'],
    'advertising accounts connect' => ['POST', '/workspaces/{w}/advertising/accounts/connect'],
    'advertising account show' => ['GET', '/workspaces/{w}/advertising/accounts/{ada}'],
    'advertising account disconnect' => ['DELETE', '/workspaces/{w}/advertising/accounts/{ada}'],
    'advertising account capabilities' => ['GET', '/workspaces/{w}/advertising/accounts/{ada}/capabilities'],
    'advertising account sync' => ['POST', '/workspaces/{w}/advertising/accounts/{ada}/sync'],
    'advertising campaigns list' => ['GET', '/workspaces/{w}/advertising/campaigns'],
    'advertising campaigns create' => ['POST', '/workspaces/{w}/advertising/campaigns'],
    'advertising campaign show' => ['GET', '/workspaces/{w}/advertising/campaigns/{adc}'],
    'advertising campaign update' => ['PATCH', '/workspaces/{w}/advertising/campaigns/{adc}'],
    'advertising campaign validate' => ['POST', '/workspaces/{w}/advertising/campaigns/{adc}/validate'],
    'advertising campaign publish' => ['POST', '/workspaces/{w}/advertising/campaigns/{adc}/publish'],
    'advertising campaign pause' => ['POST', '/workspaces/{w}/advertising/campaigns/{adc}/pause'],
    'advertising campaign resume' => ['POST', '/workspaces/{w}/advertising/campaigns/{adc}/resume'],
    'advertising campaign reconcile' => ['POST', '/workspaces/{w}/advertising/campaigns/{adc}/reconcile'],
    'advertising briefs list' => ['GET', '/workspaces/{w}/advertising/briefs'],
    'advertising briefs create' => ['POST', '/workspaces/{w}/advertising/briefs'],
    'advertising brief show' => ['GET', '/workspaces/{w}/advertising/briefs/{adb}'],
    'advertising brief launch' => ['POST', '/workspaces/{w}/advertising/briefs/{adb}/launch'],
    'advertising creatives list' => ['GET', '/workspaces/{w}/advertising/creatives'],
    'advertising creatives create' => ['POST', '/workspaces/{w}/advertising/creatives'],
    'advertising creatives from post' => ['POST', '/workspaces/{w}/advertising/creatives/from-post'],
    'advertising creative validate' => ['POST', '/workspaces/{w}/advertising/creatives/{adcr}/validate'],
    'advertising creative previews' => ['GET', '/workspaces/{w}/advertising/creatives/{adcr}/previews'],
    'advertising audiences list' => ['GET', '/workspaces/{w}/advertising/audiences'],
    'advertising audiences create' => ['POST', '/workspaces/{w}/advertising/audiences'],
    'advertising tracking list' => ['GET', '/workspaces/{w}/advertising/tracking'],
    'advertising tracking create' => ['POST', '/workspaces/{w}/advertising/tracking'],
    'advertising tracking events' => ['POST', '/workspaces/{w}/advertising/tracking/events'],
    'advertising tracking utm' => ['POST', '/workspaces/{w}/advertising/tracking/utm'],
    'advertising leads list' => ['GET', '/workspaces/{w}/advertising/leads'],
    'advertising lead update' => ['PATCH', '/workspaces/{w}/advertising/leads/{adl}'],
    'advertising lead sync crm' => ['POST', '/workspaces/{w}/advertising/leads/{adl}/sync-crm'],
    'advertising rules list' => ['GET', '/workspaces/{w}/advertising/rules'],
    'advertising rules create' => ['POST', '/workspaces/{w}/advertising/rules'],
    'advertising rule dry run' => ['POST', '/workspaces/{w}/advertising/rules/{adr}/dry-run'],
    'advertising recommendations list' => ['GET', '/workspaces/{w}/advertising/recommendations'],
    'advertising recommendation execute' => ['POST', '/workspaces/{w}/advertising/recommendations/{adrec}/execute'],
    'advertising guardrails list' => ['GET', '/workspaces/{w}/advertising/guardrails'],
    'advertising guardrails upsert' => ['PUT', '/workspaces/{w}/advertising/guardrails'],
    'advertising audit logs' => ['GET', '/workspaces/{w}/advertising/audit-logs'],
    'advertising fx rates' => ['GET', '/workspaces/{w}/advertising/fx-rates'],
    'growth candidates' => ['GET', '/workspaces/{w}/growth/candidates'],
    'create growth plan' => ['POST', '/workspaces/{w}/growth/plans'],
    'update growth plan' => ['PATCH', '/workspaces/{w}/growth/plans/{V}'],
    'delete growth plan' => ['DELETE', '/workspaces/{w}/growth/plans/{V}'],
    'add growth plan item' => ['POST', '/workspaces/{w}/growth/plans/{V}/items'],
    'remove growth plan item' => ['DELETE', '/workspaces/{w}/growth/plans/{V}/items/{W}'],
    'ugc catalog' => ['GET', '/workspaces/{w}/ugc/catalog'],
    'ugc creators' => ['GET', '/workspaces/{w}/ugc/creators'],
    'add ugc creator' => ['POST', '/workspaces/{w}/ugc/creators'],
    'update ugc creator' => ['PATCH', '/workspaces/{w}/ugc/creators/{e}'],
    'ugc campaigns' => ['GET', '/workspaces/{w}/ugc/campaigns'],
    'create ugc campaign' => ['POST', '/workspaces/{w}/ugc/campaigns'],
    'show ugc campaign' => ['GET', '/workspaces/{w}/ugc/campaigns/{h}'],
    'update ugc campaign' => ['PATCH', '/workspaces/{w}/ugc/campaigns/{h}'],
    'open ugc campaign' => ['POST', '/workspaces/{w}/ugc/campaigns/{h}/open'],
    'close ugc campaign' => ['POST', '/workspaces/{w}/ugc/campaigns/{h}/close'],
    'invite creator' => ['POST', '/workspaces/{w}/ugc/campaigns/{h}/participants'],
    'update participant' => ['PATCH', '/workspaces/{w}/ugc/participants/{j}'],
    'propose licence' => ['POST', '/workspaces/{w}/ugc/campaigns/{h}/licences'],
    'revoke licence' => ['POST', '/workspaces/{w}/ugc/licences/{p}/revoke'],
    'record release' => ['POST', '/workspaces/{w}/ugc/campaigns/{h}/releases'],
    'add milestone' => ['POST', '/workspaces/{w}/ugc/campaigns/{h}/milestones'],
    'update milestone' => ['PATCH', '/workspaces/{w}/ugc/milestones/{t}'],
    'campaign deliverables' => ['GET', '/workspaces/{w}/ugc/campaigns/{h}/deliverables'],
    'show deliverable' => ['GET', '/workspaces/{w}/ugc/deliverables/{u}'],
    'comment on deliverable' => ['POST', '/workspaces/{w}/ugc/deliverables/{u}/comments'],
    'approve deliverable' => ['POST', '/workspaces/{w}/ugc/deliverables/{u}/approve'],
    'request deliverable changes' => ['POST', '/workspaces/{w}/ugc/deliverables/{u}/request-changes'],
    'reject deliverable' => ['POST', '/workspaces/{w}/ugc/deliverables/{u}/reject'],
    'add deliverable to library' => ['POST', '/workspaces/{w}/ugc/deliverables/{u}/add-to-library'],
    'revise deliverable' => ['POST', '/workspaces/{w}/ugc/deliverables/{u}/revisions'],
    'upload evidence' => ['POST', '/workspaces/{w}/ugc/evidence/uploads'],
    'show ugc file' => ['GET', '/workspaces/{w}/ugc/files/{E}'],
    'complete ugc upload' => ['POST', '/workspaces/{w}/ugc/files/{E}/complete'],
    'my ugc campaigns' => ['GET', '/workspaces/{w}/ugc/my/campaigns'],
    'my ugc campaign' => ['GET', '/workspaces/{w}/ugc/my/campaigns/{h}'],
    'answer ugc invitation' => ['POST', '/workspaces/{w}/ugc/my/campaigns/{h}/respond'],
    'upload ugc submission' => ['POST', '/workspaces/{w}/ugc/my/campaigns/{h}/uploads'],
    'submit deliverable' => ['POST', '/workspaces/{w}/ugc/my/campaigns/{h}/deliverables'],
    'accept licence' => ['POST', '/workspaces/{w}/ugc/licences/{p}/accept'],
    'billing overview' => ['GET', '/workspaces/{w}/billing'],
    'billing plans' => ['GET', '/workspaces/{w}/billing/plans'],
    'demo progress' => ['GET', '/workspaces/{w}/demo/progress'],
    'start checkout' => ['POST', '/workspaces/{w}/billing/checkout'],
    'buy credits' => ['POST', '/workspaces/{w}/billing/credits/checkout'],
    'change plan' => ['POST', '/workspaces/{w}/billing/subscription/change'],
    'renew subscription' => ['POST', '/workspaces/{w}/billing/subscription/renew'],
    'cancel subscription' => ['POST', '/workspaces/{w}/billing/subscription/cancel'],
    'resume subscription' => ['POST', '/workspaces/{w}/billing/subscription/resume'],
    'billing portal' => ['POST', '/workspaces/{w}/billing/portal'],
    'invoices' => ['GET', '/workspaces/{w}/billing/invoices'],
    'simulated checkout' => ['GET', '/workspaces/{w}/billing/simulated/checkout/{o}'],
    'complete simulated checkout' => ['POST', '/workspaces/{w}/billing/simulated/checkout/{o}/complete'],
    'simulated renewal' => ['POST', '/workspaces/{w}/billing/simulated/renew'],
    'list clients' => ['GET', '/workspaces/{w}/clients'],
    'create client' => ['POST', '/workspaces/{w}/clients'],
    'update client limits' => ['PATCH', '/workspaces/{w}/clients/{l}'],
    'release client' => ['POST', '/workspaces/{w}/clients/{l}/release'],
    'white-label settings' => ['GET', '/workspaces/{w}/white-label'],
    'update white-label' => ['PUT', '/workspaces/{w}/white-label'],
    'set custom domain' => ['PUT', '/workspaces/{w}/white-label/domain'],
    'verify custom domain' => ['POST', '/workspaces/{w}/white-label/domain/verify'],
    'remove custom domain' => ['DELETE', '/workspaces/{w}/white-label/domain'],
    'assign social account' => ['PATCH', '/workspaces/{w}/social-accounts/{s}'],
]);

$body = ['name' => 'Hacked', 'role_keys' => ['viewer'], 'email' => 'x@example.com', 'role_key' => 'viewer', 'revision' => 1, 'profile' => [], 'filename' => 'x.png', 'content_type' => 'image/png', 'size_bytes' => 10, 'brand_id' => null, 'version_id' => '01900000-0000-7000-8000-000000000000', 'base_version_id' => '01900000-0000-7000-8000-000000000000', 'comment' => 'x', 'publish_now' => true, 'type' => 'hide', 'url' => 'https://news.example.org/feed', 'topics' => [], 'filters' => ['mode' => 'saved'], 'api_key' => 'sk-attacker-12345678', 'resolved' => true, 'status' => 'done', 'billing_mode' => 'auto', 'provider' => 'simulated', 'stopped' => false, 'paused' => false, 'mode' => 'assistant', 'plan' => 'pro', 'interval' => 'month', 'pack' => 'credits-10k', 'outcome' => 'decline', 'limits' => ['seats' => 1, 'brands' => 1, 'social_accounts' => 1, 'monthly_ai_credits' => 1], 'domain' => 'app.example.org', 'accept' => true, 'low_credit_threshold' => 200, 'title' => 'T', 'body' => 'B', 'permissions' => ['workspace.view']];

it('lets the workspace owner reach the same endpoint (positive control)', function (string $method, string $path) use ($body): void {
    // Guards against the isolation tests passing vacuously because the route itself 404s.
    $url = '/api/v1'.strtr($path, ['{w}' => $this->beta->id, '{m}' => addMemberForControl($this->beta), '{i}' => $this->betaInvite->id, '{b}' => $this->betaBrand, '{a}' => $this->betaMedia, '{c}' => $this->betaConnection, '{s}' => $this->betaAccount, '{n}' => $this->betaContent, '{d}' => $this->betaDestination, '{f}' => $this->betaItem, '{r}' => $this->betaSource, '{v}' => $this->betaView, '{g}' => $this->betaGeneration, '{img}' => $this->betaImageJob, '{rk}' => $this->betaCustomRole, '{tk}' => $this->betaTask, '{sr}' => $this->betaSavedReply, '{wsr}' => $this->betaWaSavedReply, '{k}' => $this->betaComment, '{x}' => $this->betaConversation, '{y}' => $this->betaWorkflow, '{z}' => $this->betaRun, '{q}' => $this->betaStep, '{l}' => $this->betaClient, '{o}' => $this->betaCheckout, '{e}' => $this->betaCreator, '{h}' => $this->betaCampaign, '{j}' => $this->betaParticipant, '{p}' => $this->betaGrant, '{t}' => $this->betaMilestone, '{u}' => $this->betaDeliverable, '{E}' => $this->betaFile, '{A}' => $this->betaWaNumber, '{B}' => $this->betaWaContact, '{C}' => $this->betaWaConversation, '{D}' => $this->betaWaTemplate, '{F}' => $this->betaWaFlow, '{G}' => $this->betaWaCampaign, '{H}' => $this->betaSite, '{I}' => $this->betaPage, '{J}' => $this->betaRevision, '{K}' => $this->betaRedirect, '{L}' => $this->betaSiteForm, '{M}' => $this->betaSubmission, '{N}' => $this->betaDomain, '{O}' => $this->betaRelease, '{P}' => $this->betaSiteMilestone, '{Q}' => $this->betaGbp, '{R}' => $this->betaGbpLocation, '{S}' => $this->betaGbpReview, '{T}' => $this->betaGbpReply, '{U}' => $this->betaGbpChange, '{V}' => $this->betaPlan, '{W}' => $this->betaPlanItem, '{wt}' => $this->betaWebTemplate, '{wc}' => $this->betaWebCollection, '{we}' => $this->betaWebEntry, '{rc}' => $this->betaReviewCampaign, '{cc}' => $this->betaCrmContact, '{cco}' => $this->betaCrmCompany, '{cd}' => $this->betaCrmDeal, '{ada}' => $this->betaAdAccount, '{adc}' => $this->betaAdCampaign, '{adb}' => $this->betaAdBrief, '{adcr}' => $this->betaAdCreative, '{adl}' => $this->betaAdLead, '{adr}' => $this->betaAdRule, '{adrec}' => $this->betaAdRec]);

    $status = $this->actingAs($this->bob)->json($method, $url, $body)->status();
    expect($status)->not->toBe(404)->and($status)->toBeLessThan(500);
})->with('workspace endpoints');

it('hides another tenant\'s workspace as not found', function (string $method, string $path) use ($body): void {
    $url = '/api/v1'.strtr($path, ['{w}' => $this->beta->id, '{m}' => $this->betaMember->id, '{i}' => $this->betaInvite->id, '{b}' => $this->betaBrand, '{a}' => $this->betaMedia, '{c}' => $this->betaConnection, '{s}' => $this->betaAccount, '{n}' => $this->betaContent, '{d}' => $this->betaDestination, '{f}' => $this->betaItem, '{r}' => $this->betaSource, '{v}' => $this->betaView, '{g}' => $this->betaGeneration, '{img}' => $this->betaImageJob, '{rk}' => $this->betaCustomRole, '{tk}' => $this->betaTask, '{sr}' => $this->betaSavedReply, '{wsr}' => $this->betaWaSavedReply, '{k}' => $this->betaComment, '{x}' => $this->betaConversation, '{y}' => $this->betaWorkflow, '{z}' => $this->betaRun, '{q}' => $this->betaStep, '{l}' => $this->betaClient, '{o}' => $this->betaCheckout, '{e}' => $this->betaCreator, '{h}' => $this->betaCampaign, '{j}' => $this->betaParticipant, '{p}' => $this->betaGrant, '{t}' => $this->betaMilestone, '{u}' => $this->betaDeliverable, '{E}' => $this->betaFile, '{A}' => $this->betaWaNumber, '{B}' => $this->betaWaContact, '{C}' => $this->betaWaConversation, '{D}' => $this->betaWaTemplate, '{F}' => $this->betaWaFlow, '{G}' => $this->betaWaCampaign, '{H}' => $this->betaSite, '{I}' => $this->betaPage, '{J}' => $this->betaRevision, '{K}' => $this->betaRedirect, '{L}' => $this->betaSiteForm, '{M}' => $this->betaSubmission, '{N}' => $this->betaDomain, '{O}' => $this->betaRelease, '{P}' => $this->betaSiteMilestone, '{Q}' => $this->betaGbp, '{R}' => $this->betaGbpLocation, '{S}' => $this->betaGbpReview, '{T}' => $this->betaGbpReply, '{U}' => $this->betaGbpChange, '{V}' => $this->betaPlan, '{W}' => $this->betaPlanItem, '{wt}' => $this->betaWebTemplate, '{wc}' => $this->betaWebCollection, '{we}' => $this->betaWebEntry, '{rc}' => $this->betaReviewCampaign, '{cc}' => $this->betaCrmContact, '{cco}' => $this->betaCrmCompany, '{cd}' => $this->betaCrmDeal, '{ada}' => $this->betaAdAccount, '{adc}' => $this->betaAdCampaign, '{adb}' => $this->betaAdBrief, '{adcr}' => $this->betaAdCreative, '{adl}' => $this->betaAdLead, '{adr}' => $this->betaAdRule, '{adrec}' => $this->betaAdRec]);

    $this->actingAs($this->alice)->json($method, $url, $body)
        ->assertNotFound()
        ->assertJsonPath('error.code', 'not_found');
})->with('workspace endpoints');

it('does not resolve another tenant\'s child IDs under one\'s own workspace', function (string $method, string $path) use ($body): void {
    if (! preg_match('/\{[mibacsndfrvgkxyzqloehjptuEABCDFGHIJKLMNOPQRSTUVW]\}|\{(wt|wc|we|rc|cc|cco|cd|ada|adc|adb|adcr|adl|adr|adrec)\}/', $path)) {
        expect(true)->toBeTrue(); // only child-resource routes apply

        return;
    }
    $url = '/api/v1'.strtr($path, ['{w}' => $this->alpha->id, '{m}' => $this->betaMember->id, '{i}' => $this->betaInvite->id, '{b}' => $this->betaBrand, '{a}' => $this->betaMedia, '{c}' => $this->betaConnection, '{s}' => $this->betaAccount, '{n}' => $this->betaContent, '{d}' => $this->betaDestination, '{f}' => $this->betaItem, '{r}' => $this->betaSource, '{v}' => $this->betaView, '{g}' => $this->betaGeneration, '{img}' => $this->betaImageJob, '{rk}' => $this->betaCustomRole, '{tk}' => $this->betaTask, '{sr}' => $this->betaSavedReply, '{wsr}' => $this->betaWaSavedReply, '{k}' => $this->betaComment, '{x}' => $this->betaConversation, '{y}' => $this->betaWorkflow, '{z}' => $this->betaRun, '{q}' => $this->betaStep, '{l}' => $this->betaClient, '{o}' => $this->betaCheckout, '{e}' => $this->betaCreator, '{h}' => $this->betaCampaign, '{j}' => $this->betaParticipant, '{p}' => $this->betaGrant, '{t}' => $this->betaMilestone, '{u}' => $this->betaDeliverable, '{E}' => $this->betaFile, '{A}' => $this->betaWaNumber, '{B}' => $this->betaWaContact, '{C}' => $this->betaWaConversation, '{D}' => $this->betaWaTemplate, '{F}' => $this->betaWaFlow, '{G}' => $this->betaWaCampaign, '{H}' => $this->betaSite, '{I}' => $this->betaPage, '{J}' => $this->betaRevision, '{K}' => $this->betaRedirect, '{L}' => $this->betaSiteForm, '{M}' => $this->betaSubmission, '{N}' => $this->betaDomain, '{O}' => $this->betaRelease, '{P}' => $this->betaSiteMilestone, '{Q}' => $this->betaGbp, '{R}' => $this->betaGbpLocation, '{S}' => $this->betaGbpReview, '{T}' => $this->betaGbpReply, '{U}' => $this->betaGbpChange, '{V}' => $this->betaPlan, '{W}' => $this->betaPlanItem, '{wt}' => $this->betaWebTemplate, '{wc}' => $this->betaWebCollection, '{we}' => $this->betaWebEntry, '{rc}' => $this->betaReviewCampaign, '{cc}' => $this->betaCrmContact, '{cco}' => $this->betaCrmCompany, '{cd}' => $this->betaCrmDeal, '{ada}' => $this->betaAdAccount, '{adc}' => $this->betaAdCampaign, '{adb}' => $this->betaAdBrief, '{adcr}' => $this->betaAdCreative, '{adl}' => $this->betaAdLead, '{adr}' => $this->betaAdRule, '{adrec}' => $this->betaAdRec]);

    $this->actingAs($this->alice)->json($method, $url, $body)->assertNotFound();
})->with('workspace endpoints');

it('leaves the other tenant\'s data untouched after the attempts', function () use ($body): void {
    foreach (['PATCH', 'DELETE'] as $method) {
        $this->actingAs($this->alice)->json($method, "/api/v1/workspaces/{$this->beta->id}/members/{$this->betaMember->id}", $body);
    }
    $this->actingAs($this->alice)->deleteJson("/api/v1/workspaces/{$this->alpha->id}/invitations/{$this->betaInvite->id}");

    expect($this->beta->fresh()?->name)->toBe('Beta')
        ->and(membershipOf($this->bob, $this->beta)->roleKeys())->toBe(['owner'])
        ->and(Invitation::query()->findOrFail($this->betaInvite->id)->isPending())->toBeTrue();
});

it('lists only the caller\'s own workspaces', function (): void {
    $this->actingAs($this->alice)->getJson('/api/v1/workspaces')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->alpha->id);
});

it('treats a suspended membership as no access', function (): void {
    $member = addMember($this->beta, ['admin'], twoFactor: true);
    membershipOf($member, $this->beta)->update(['status' => 'suspended']);

    $this->actingAs($member)->getJson("/api/v1/workspaces/{$this->beta->id}")->assertNotFound();
    expect(app(WorkspaceAccess::class)->activeMembership($member, $this->beta))->toBeNull();
});

it('rejects malformed workspace IDs as not found', function (): void {
    $this->actingAs($this->alice)->getJson('/api/v1/workspaces/not-a-uuid')->assertNotFound();
});

it('keeps audit events per workspace', function (): void {
    app(AuditLog::class)->record('test.beta_only', $this->beta);

    $actions = collect($this->actingAs($this->alice)->getJson("/api/v1/workspaces/{$this->alpha->id}/audit-events")->json('data'))->pluck('action');
    expect($actions)->not->toContain('test.beta_only')->and($actions)->toContain('workspace.created');
});

function addMemberForControl($workspace): string
{
    return membershipOf(addMember($workspace, ['viewer']), $workspace)->id;
}
