<?php

declare(strict_types=1);

use App\Modules\Agency\Application\TxtResolver;
use App\Modules\Automation\Application\AutomationEvents;
use App\Modules\Billing\Domain\Subscription;
use App\Modules\Feed\Application\FeedEntry;
use App\Modules\Feed\Application\FeedIngestor;
use App\Modules\Feed\Domain\FeedSource;
use App\Modules\Feed\Fetching\HostResolver;
use App\Modules\Identity\Domain\User;
use App\Modules\Inbox\Application\InboxSyncer;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\Inbox\Domain\InboxMessage;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Media\Jobs\ProcessMediaAsset;
use App\Modules\SocialConnections\Domain\AccountCapability;
use App\Modules\SocialConnections\Domain\ProviderSyncState;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;
use App\Modules\Tenancy\Application\WorkspaceProvisioner;
use App\Modules\Tenancy\Domain\MembershipStatus;
use App\Modules\Tenancy\Domain\Role;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use App\Modules\Tenancy\Domain\WorkspaceType;
use App\Modules\WhatsApp\Application\Providers;
use App\Modules\WhatsApp\Domain\WaNumber;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

/** A verified user (optionally with two-factor) who owns a new organization workspace. */
function orgOwner(bool $twoFactor = true, string $name = 'Acme'): array
{
    $factory = User::factory();
    $user = ($twoFactor ? $factory->withTwoFactor() : $factory)->create();
    $workspace = app(WorkspaceProvisioner::class)->createOrganization($user, ['name' => $name]);

    return [$user, $workspace];
}

function personalWorkspaceOf(User $user): Workspace
{
    return Workspace::query()->where('owner_user_id', $user->id)->where('type', WorkspaceType::Personal)->first()
        ?? app(WorkspaceProvisioner::class)->createPersonal($user);
}

/** Adds a member with the given system roles; returns the user. */
function addMember(Workspace $workspace, array $roles, bool $twoFactor = false, ?User $user = null): User
{
    $user ??= ($twoFactor ? User::factory()->withTwoFactor() : User::factory())->create();
    $membership = WorkspaceMembership::query()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
        'status' => MembershipStatus::Active,
        'joined_at' => now(),
    ]);
    $membership->roles()->attach(Role::query()->whereNull('workspace_id')->whereIn('key', $roles)->pluck('id'));

    return $user;
}

function membershipOf(User $user, Workspace $workspace): WorkspaceMembership
{
    return WorkspaceMembership::query()->where('user_id', $user->id)->where('workspace_id', $workspace->id)->firstOrFail();
}

function currentTotp(): string
{
    return (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP');
}

/** A real PNG of the given size, generated in memory. */
function pngBytes(int $width = 64, int $height = 48): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 56, 92, 229));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

function createBrand($test, $workspace, string $name = 'Northwind Coffee'): array
{
    return $test->postJson("/api/v1/workspaces/{$workspace->id}/brands", ['name' => $name])->assertCreated()->json('data');
}

/**
 * Runs the real OAuth flow against the test network: start, "consent" with a scenario (the code
 * carries the PKCE challenge, as the consent page does), then the browser callback.
 *
 * @return array{response: TestResponse, state: string, code: string}
 */
function connectTestNetwork($test, $user, $workspace, string $scenario = 'full', ?string $brandId = null): array
{
    $start = $test->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/integrations/test_network/authorize", array_filter(['brand_id' => $brandId]))
        ->assertOk();
    parse_str((string) parse_url($start->json('authorization_url'), PHP_URL_QUERY), $q);
    $code = "tn.{$scenario}.{$q['code_challenge']}";

    return ['response' => $test->get('/api/v1/oauth/test_network/callback?'.http_build_query(['state' => $q['state'], 'code' => $code])), 'state' => $q['state'], 'code' => $code];
}

function connectionOf($workspace): SocialConnection
{
    return SocialConnection::query()->where('workspace_id', $workspace->id)->latest()->firstOrFail();
}

/**
 * An organization workspace with a brand and two test-network accounts attached to it.
 *
 * @return array{owner: User, ws: Workspace, brand: string, business: string, creator: string}
 */
function publishingSetup($test, bool $selfApproval = true): array
{
    [$owner, $ws] = orgOwner();
    $ws->update(['allow_self_approval' => $selfApproval]);
    $brand = createBrand($test->actingAs($owner), $ws)['id'];
    connectTestNetwork($test, $owner, $ws, 'full', $brand);
    $accounts = SocialAccount::query()->where('workspace_id', $ws->id)->pluck('id', 'display_name');
    $test->actingAs($owner);

    return ['owner' => $owner, 'ws' => $ws, 'brand' => $brand, 'business' => $accounts['Test Business Page'], 'creator' => $accounts['Test Creator Profile']];
}

/** Creates a draft; returns the ContentItem JSON. */
function draftContent($test, array $s, array $overrides = []): array
{
    return $test->postJson("/api/v1/workspaces/{$s['ws']->id}/content", array_merge([
        'brand_id' => $s['brand'],
        'title' => 'Launch post',
        'text' => 'Fresh cold brew is here.',
        'destinations' => [['social_account_id' => $s['business']]],
    ], $overrides))->assertCreated()->json('data');
}

/** Draft -> approved; returns the ContentItem JSON. */
function approvedContent($test, array $s, array $overrides = []): array
{
    $item = draftContent($test, $s, $overrides);

    return $test->postJson("/api/v1/workspaces/{$s['ws']->id}/content/{$item['id']}/approve", ['version_id' => $item['current_version']['id']])
        ->assertOk()->json('data');
}

/** A processed, ready image in the workspace library. */
function readyMedia($test, $ws, string $bytes, string $mime = 'image/jpeg', string $rights = 'owned'): string
{
    $asset = new MediaAsset;
    $asset->id = (string) Str::uuid7();
    $asset->forceFill([
        'workspace_id' => $ws->id, 'storage_key' => MediaAsset::keyFor($ws->id, $asset->id),
        'filename' => 'photo.jpg', 'declared_mime' => $mime, 'size_bytes' => strlen($bytes), 'status' => 'processing', 'rights_status' => $rights,
    ])->save();
    $test->storage->uploadAs($asset->storage_key, $bytes);
    (new ProcessMediaAsset($asset->id))->handle($test->storage);

    return $asset->id;
}

/** A JPEG carrying an EXIF segment (APP1), as phone photos with GPS do. */
function jpegWithExif(): string
{
    $image = imagecreatetruecolor(40, 30);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0MM\0*\0\0\0\x08\0\0"; // minimal TIFF header, zero IFD entries
    $segment = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;

    return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
}

/** Resolves hostnames from a map instead of DNS; unknown hosts get a public documentation-free address. */
final class FakeHostResolver implements HostResolver
{
    /** @param array<string, list<string>> $map */
    public function __construct(public array $map = []) {}

    public function resolve(string $host): array
    {
        return $this->map[$host] ?? ['93.184.215.14'];
    }
}

/** @param array<string, list<string>> $map */
function fakeDns(array $map = []): FakeHostResolver
{
    $resolver = new FakeHostResolver($map);
    app()->instance(HostResolver::class, $resolver);

    return $resolver;
}

/** @param list<array{title: string, link: string, description?: string, category?: string, date?: string}> $items */
function rssFeed(string $title = 'Coffee Trade News', array $items = []): string
{
    $items = $items ?: [
        ['title' => 'Cold brew sales keep climbing', 'link' => 'https://news.example.org/cold-brew', 'description' => '<p>Cold brew is <b>booming</b>.</p><script>alert(1)</script>', 'category' => 'Coffee', 'date' => now()->subHours(2)->toRfc2822String()],
        ['title' => 'Packaging trends for 2027', 'link' => 'https://news.example.org/packaging', 'description' => 'Compostable cups go mainstream.', 'category' => 'Packaging', 'date' => now()->subDays(3)->toRfc2822String()],
    ];
    $xml = '';
    foreach ($items as $i) {
        $xml .= '<item><title>'.htmlspecialchars($i['title']).'</title><link>'.htmlspecialchars($i['link']).'</link>'
            .'<description>'.htmlspecialchars($i['description'] ?? '').'</description>'
            .(isset($i['category']) ? '<category>'.htmlspecialchars($i['category']).'</category>' : '')
            .'<pubDate>'.($i['date'] ?? now()->toRfc2822String()).'</pubDate></item>';
    }

    return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>'.htmlspecialchars($title).'</title><link>https://news.example.org/</link><language>en-us</language>'.$xml.'</channel></rss>';
}

/** A followed feed with stored items, without network access. */
function seedFeed($workspace, array $items = [], ?string $brandId = null): FeedSource
{
    $source = FeedSource::query()->create([
        'workspace_id' => $workspace->id, 'kind' => 'rss', 'brand_id' => $brandId,
        'url' => 'https://news.example.org/feed-'.Str::random(6), 'url_hash' => hash('sha256', Str::random()),
        'title' => 'Seeded feed', 'last_fetched_at' => now(), 'last_success_at' => now(), 'next_fetch_at' => now()->addHour(),
    ]);
    $entries = [];
    foreach ($items ?: [['title' => 'Seeded item', 'text' => 'Something happened.']] as $n => $i) {
        $entries[] = new FeedEntry(
            externalId: 'seed-'.$n.'-'.Str::random(4),
            url: $i['url'] ?? 'https://news.example.org/'.Str::random(8),
            title: $i['title'], text: $i['text'] ?? null, author: null,
            publishedAt: $i['at'] ?? now()->subHours($n + 1), topics: $i['topics'] ?? [],
        );
    }
    app(FeedIngestor::class)->store($source, $entries);

    return $source;
}

/**
 * A brand with an approved profile (voice, a confirmed claim, an avoided term, a prohibited claim).
 *
 * @return string brand id
 */
function approvedBrand($test, $ws, string $name = 'Northwind Coffee'): string
{
    $brand = createBrand($test, $ws, $name)['id'];
    $url = "/api/v1/workspaces/{$ws->id}/brands/{$brand}/profile/draft";
    $test->putJson($url, ['revision' => 1, 'profile' => [
        'positioning' => 'Small-batch coffee for busy mornings',
        'voice' => ['tone' => ['warm', 'direct'], 'avoided_terms' => ['cheap']],
        'content_pillars' => [['name' => 'Cold brew']],
        'products' => [['name' => 'Oat latte', 'claims' => [['text' => 'Made with oat milk', 'source' => 'manual']]]],
        'rules' => [['type' => 'prohibited_claim', 'text' => 'Never claim health benefits', 'severity' => 'block']],
    ]])->assertSuccessful();
    $test->postJson("{$url}/approve", ['revision' => 2])->assertOk();

    return $brand;
}

/** Enables the OpenAI adapter with a test model and price, for BYOK tests over faked HTTP. */
function enableOpenAiForTests(): void
{
    config([
        'ai.providers.openai.model' => 'test-model',
        'ai.providers.openai.price' => ['input_usd_per_mtok' => 2.0, 'output_usd_per_mtok' => 8.0, 'source' => 'test', 'verified_at' => now()->toDateString()],
        'ai.providers.openai.managed_key' => null,
    ]);
}

/**
 * Organization with an approved brand and two test-network accounts assigned to it.
 *
 * @return array{owner: User, ws: Workspace, brand: string, business: string, creator: string}
 */
function automationSetup($test): array
{
    [$owner, $ws] = orgOwner();
    $test->actingAs($owner);
    $brand = approvedBrand($test, $ws);
    connectTestNetwork($test, $owner, $ws, 'full', $brand);
    $test->actingAs($owner);
    $accounts = SocialAccount::query()->where('workspace_id', $ws->id)->pluck('id', 'display_name');

    return ['owner' => $owner, 'ws' => $ws, 'brand' => $brand, 'business' => $accounts['Test Business Page'], 'creator' => $accounts['Test Creator Profile']];
}

/** Creates a workflow from a definition and activates it. Returns the workflow JSON. */
function activeWorkflow($test, array $s, array $definition, string $mode = 'copilot'): array
{
    $base = "/api/v1/workspaces/{$s['ws']->id}/automation/workflows";
    $wf = $test->postJson($base, ['name' => 'Test workflow', 'definition' => $definition])->assertCreated()->json('data');

    return $test->postJson("{$base}/{$wf['id']}/activate", ['mode' => $mode])->assertOk()->json('data');
}

/** Pulls new comments for an account (as the scheduler would). */
function pullComments(string $accountId): void
{
    ProviderSyncState::query()->update(['next_sync_at' => now()->subMinute()]);
    // Stands in for the hourly permission re-check when tests move the clock forward.
    AccountCapability::query()->update(['expires_at' => now()->addDay()]);
    app(InboxSyncer::class)->sync(SocialAccount::query()->findOrFail($accountId));
}

/** One new comment arriving now, recorded and announced exactly as InboxSyncer does. Returns the message. */
function arrivingComment(string $accountId, string $text, string $author = 'Visitor'): InboxMessage
{
    $account = SocialAccount::query()->findOrFail($accountId);
    $external = 'test:'.Str::random(8);
    $conversation = InboxConversation::query()->create([
        'workspace_id' => $account->workspace_id, 'social_account_id' => $account->id, 'brand_id' => $account->brand_id,
        'external_id' => $external, 'author_name' => $author, 'last_message_at' => now(),
    ]);
    $message = InboxMessage::query()->create([
        'workspace_id' => $account->workspace_id, 'inbox_conversation_id' => $conversation->id, 'direction' => 'in',
        'external_id' => $external, 'author_name' => $author, 'body' => $text, 'status' => 'received', 'occurred_at' => now(),
    ]);
    app(AutomationEvents::class)->emit('comment.received', $account->workspace_id, "comment:{$message->id}", [
        'conversation_id' => $conversation->id, 'message_id' => $message->id, 'account_id' => $account->id,
        'brand_id' => $conversation->brand_id, 'text' => $text, 'title' => "Comment from {$author}",
    ], now());

    return $message;
}

/** Gives a workspace a live subscription directly (as if the gateway had confirmed it). */
function subscribe(Workspace $workspace, string $plan = 'agency', string $status = 'active'): Subscription
{
    return Subscription::query()->updateOrCreate(['workspace_id' => $workspace->id], [
        'plan_key' => $plan, 'interval' => 'month', 'status' => $status, 'gateway' => 'simulated',
        'gateway_customer_id' => 'sim_cus_'.substr($workspace->id, 0, 8), 'gateway_subscription_id' => 'sim_sub_'.Str::random(10),
        'current_period_start' => now(), 'current_period_end' => now()->addMonth(),
    ]);
}

/** Starts checkout through the API and pays on the simulated gateway's page. Returns the checkout id. */
function checkoutAndPay($test, Workspace $workspace, string $plan = 'pro', string $interval = 'month', string $outcome = 'pay'): string
{
    $url = $test->postJson("/api/v1/workspaces/{$workspace->id}/billing/checkout", ['plan' => $plan, 'interval' => $interval])->assertOk()->json('data.url');
    $session = basename((string) parse_url((string) $url, PHP_URL_PATH));
    $test->postJson("/api/v1/workspaces/{$workspace->id}/billing/simulated/checkout/{$session}/complete", ['outcome' => $outcome])->assertOk();

    return $session;
}

/** A Stripe-style signed webhook request. */
function stripeWebhook($test, array $event, ?string $secret = null, ?int $timestamp = null)
{
    $payload = (string) json_encode($event);
    $t = $timestamp ?? time();
    $sig = hash_hmac('sha256', "{$t}.{$payload}", $secret ?? (string) config('billing.stripe.webhook_secret'));

    return $test->call('POST', '/api/v1/billing/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => "t={$t},v1={$sig}", 'CONTENT_TYPE' => 'application/json'], $payload);
}

final class FakeTxtResolver implements TxtResolver
{
    /** @param array<string, list<string>> $records */
    public function __construct(public array $records = []) {}

    public function txt(string $name): array
    {
        return $this->records[$name] ?? [];
    }
}

/** A complete UGC brief for a brand. */
function ugcBrief(string $brandId, array $overrides = []): array
{
    return array_replace_recursive([
        'brand_id' => $brandId, 'name' => 'Cold brew summer', 'objective' => 'Show how easy cold brew is at home',
        'audience' => 'Busy coffee lovers, 25–40', 'product' => 'Cold brew concentrate', 'key_messages' => ['Ready in seconds'],
        'platforms' => ['test_network'], 'deliverables' => [['kind' => 'photo', 'quantity' => 2]], 'budget' => 150000, 'currency' => 'USD',
        'deadline' => now()->addMonth()->toDateString(),
        'rights' => ['channels' => ['test_network', 'instagram'], 'territories' => ['worldwide'], 'term_days' => 365, 'paid_usage' => false, 'edits_allowed' => true],
    ], $overrides);
}

/**
 * An owner with an open UGC campaign, a creator in the directory, and that creator signed in as a
 * workspace member with the Creator role.
 *
 * @return array{owner: User, ws: Workspace, brand: string, campaign: string, creator: string, creatorUser: User, base: string}
 */
function ugcSetup($test): array
{
    [$owner, $ws] = orgOwner(name: 'Northwind');
    $base = "/api/v1/workspaces/{$ws->id}/ugc";
    $test->actingAs($owner);
    $brand = createBrand($test, $ws)['id'];
    $creator = $test->postJson("{$base}/creators", ['name' => 'Maya Lens', 'email' => 'maya@example.com', 'handle' => '@mayalens', 'country' => 'us', 'languages' => ['en'], 'niches' => ['coffee']])->assertCreated()->json('data.id');
    $campaign = $test->postJson("{$base}/campaigns", ugcBrief($brand))->assertCreated()->json('data.id');
    $test->postJson("{$base}/campaigns/{$campaign}/open")->assertOk();
    $creatorUser = addMember($ws, ['creator'], user: User::factory()->create(['email' => 'maya@example.com', 'name' => 'Maya Lens']));

    return ['owner' => $owner, 'ws' => $ws, 'brand' => $brand, 'campaign' => $campaign, 'creator' => $creator, 'creatorUser' => $creatorUser, 'base' => $base];
}

/** The creator joins the campaign (invited with a fee, then accepts). */
function ugcJoin($test, array $s, ?int $fee = 50000): void
{
    $test->actingAs($s['owner'])->postJson("{$s['base']}/campaigns/{$s['campaign']}/participants", ['creator_id' => $s['creator'], 'fee' => $fee])->assertCreated();
    $test->actingAs($s['creatorUser'])->postJson("{$s['base']}/my/campaigns/{$s['campaign']}/respond", ['accept' => true])->assertOk();
}

/** Uploads a file as the signed-in person (creator submission, or brand evidence when $campaign is null). */
function ugcUpload($test, array $s, string $bytes, ?string $campaign = null, string $name = 'shot.png', string $type = 'image/png'): string
{
    $url = $campaign !== null ? "{$s['base']}/my/campaigns/{$campaign}/uploads" : "{$s['base']}/evidence/uploads";
    $id = $test->postJson($url, ['filename' => $name, 'content_type' => $type, 'size_bytes' => strlen($bytes)])->assertCreated()->json('data.file.id');
    $test->storage->uploadAs(MediaAsset::keyFor($s['ws']->id, $id), $bytes);
    $test->postJson("{$s['base']}/files/{$id}/complete")->assertOk();

    return $id;
}

/** The creator accepts a proposed licence. */
function ugcLicence($test, array $s, array $overrides = []): string
{
    $grant = $test->actingAs($s['owner'])->postJson("{$s['base']}/campaigns/{$s['campaign']}/licences", array_merge([
        'creator_id' => $s['creator'], 'channels' => ['test_network'], 'territories' => ['worldwide'],
        'starts_on' => now()->toDateString(), 'ends_on' => now()->addYear()->toDateString(),
    ], $overrides))->assertCreated()->json('data.id');
    $test->actingAs($s['creatorUser'])->postJson("{$s['base']}/licences/{$grant}/accept")->assertOk();

    return $grant;
}

/**
 * An owner with a connected simulated WhatsApp number.
 *
 * @return array{owner: User, ws: Workspace, base: string, number: string}
 */
function waSetup($test): array
{
    config(['features.whatsapp' => true, 'whatsapp.provider' => 'simulated']);
    [$owner, $ws] = orgOwner(name: 'Northwind');
    $base = "/api/v1/workspaces/{$ws->id}/whatsapp";
    $number = $test->actingAs($owner)->postJson("{$base}/numbers", ['provider' => 'simulated', 'name' => 'Northwind Coffee'])->assertCreated()->json('data.id');

    return ['owner' => $owner, 'ws' => $ws, 'base' => $base, 'number' => $number];
}

/** A customer message arriving through the simulated provider's signed webhook. */
function waInbound(array $s, string $text, string $from = '447700900123', string $name = 'Priya'): void
{
    $number = WaNumber::query()->with('account')->findOrFail($s['number']);
    app(Providers::class)->simulated()->inbound($number, $from, $name, $text);
}

/** A contact with recorded consent for a purpose. */
function waContactWithConsent($test, array $s, string $waId = '447700900123', string $purpose = 'marketing', array $tags = []): string
{
    $id = $test->postJson("{$s['base']}/contacts", ['wa_id' => '+'.$waId, 'name' => 'Priya', 'tags' => $tags])->assertCreated()->json('data.id');
    $test->postJson("{$s['base']}/contacts/{$id}/consent", ['purpose' => $purpose, 'status' => 'granted', 'method' => 'web_form', 'source' => 'Spring sign-up form', 'notice_version' => 'v3', 'evidence' => 'form-submission-881'])->assertCreated();

    return $id;
}

/** An approved template (the simulated provider approves on submit). */
function waApprovedTemplate($test, array $s, string $category = 'marketing', string $name = 'spring_offer'): string
{
    $account = WaNumber::query()->findOrFail($s['number'])->account_id;
    $id = $test->postJson("{$s['base']}/templates", ['account_id' => $account, 'name' => $name, 'language' => 'en', 'category' => $category, 'body' => 'Hi {{1}}, cold brew is back this week.', 'example' => ['Priya']])->assertCreated()->json('data.id');
    $test->postJson("{$s['base']}/templates/{$id}/submit")->assertOk();

    return $id;
}

/**
 * An organization with Website Studio on, one site and simulated hosting connected.
 *
 * @return array{owner: User, ws: Workspace, base: string, project: string, url: string}
 */
function wsSetup($test): array
{
    config(['features.website' => true, 'website.providers' => ['simulated', 'netlify']]);
    [$owner, $ws] = orgOwner(name: 'Northwind');
    $test->actingAs($owner);
    $base = "/api/v1/workspaces/{$ws->id}/websites";
    $project = $test->postJson($base, ['name' => 'Northwind Coffee', 'site_type' => 'business'])->assertCreated()->json('data.id');
    $test->postJson("{$base}/{$project}/hosting", ['provider' => 'simulated'])->assertOk();

    return ['owner' => $owner, 'ws' => $ws, 'base' => $base, 'project' => $project, 'url' => "{$base}/{$project}"];
}

/** Creates a page and (by default) approves it. Returns the page id. */
function wsPage($test, array $s, string $path, string $title, array $sections, bool $approve = true, array $seo = []): string
{
    $id = $test->postJson("{$s['url']}/pages", ['path' => $path, 'title' => $title, 'sections' => $sections,
        'seo' => $seo + ['description' => "{$title} at Northwind Coffee, small-batch roasters."]])->assertCreated()->json('data.id');
    if ($approve) {
        $test->postJson("{$s['url']}/pages/{$id}/review", ['decision' => 'approve'])->assertOk();
    }

    return $id;
}

function wsHome($test, array $s, string $heading = 'Coffee roasted this week'): string
{
    return wsPage($test, $s, '/', 'Home', [
        ['type' => 'hero', 'heading' => $heading, 'subheading' => 'Small batches, delivered fresh.', 'cta_label' => 'About us', 'cta_href' => '/about'],
        ['type' => 'text', 'heading' => 'Our beans', 'body' => "We roast on **Mondays**.\n\n- Single origin\n- Fair prices"],
    ]);
}

/**
 * An organization with Local Presence on and the fixture provider connected, with the two verified
 * sample locations managed.
 *
 * @return array{owner: User, ws: Workspace, base: string, connection: string, riverside: string, oldTown: string, kiosk: string}
 */
function gbpSetup($test): array
{
    config(['features.gbp' => true, 'gbp.policy_gate' => 'unresolved']);
    [$owner, $ws] = orgOwner(name: 'Harbour');
    $test->actingAs($owner);
    $base = "/api/v1/workspaces/{$ws->id}/local-presence";
    $connection = $test->postJson("{$base}/connections", ['provider' => 'fixture', 'attestation' => true])->assertCreated()->json('data.id');
    $locations = collect($test->getJson($base)->assertOk()->json('data.locations'))->keyBy('title');
    $ids = ['riverside' => $locations['Sample Cafe – Riverside']['id'], 'oldTown' => $locations['Sample Cafe – Old Town']['id'], 'kiosk' => $locations['Sample Cafe – Station kiosk']['id']];
    foreach ([$ids['riverside'], $ids['oldTown']] as $id) {
        $test->patchJson("{$base}/locations/{$id}", ['managed' => true])->assertOk();
    }

    return ['owner' => $owner, 'ws' => $ws, 'base' => $base, 'connection' => $connection] + $ids;
}

/** The review with this comment, as listed. */
function gbpReview($test, array $s, string $comment): array
{
    return collect($test->getJson("{$s['base']}/reviews")->assertOk()->json('data'))->firstWhere('comment', $comment)
        ?? throw new RuntimeException("No review \"{$comment}\".");
}
