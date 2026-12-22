<?php

declare(strict_types=1);

use App\Modules\Media\Domain\MediaAsset;
use App\Modules\Website\Application\Releases;
use App\Modules\Website\Application\ZipWriter;
use App\Modules\Website\Domain\WebsiteDomain;
use App\Modules\Website\Domain\WebsiteFormSubmission;
use App\Modules\Website\Domain\WebsiteProject;
use App\Modules\Website\Domain\WebsiteRelease;
use App\Modules\Website\Domain\WebsiteReleaseEvent;
use App\Modules\Website\Hosting\TxtResolver;
use App\Modules\Website\Jobs\DeployWebsiteRelease;
use App\Modules\Website\Notifications\WebsiteNotification;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    $this->s = wsSetup($this);
});

function about($test, array $s, bool $approve = true): string
{
    return wsPage($test, $s, '/about', 'About', [['type' => 'text', 'heading' => 'Who we are', 'body' => 'Two friends and a roaster. [Read our story](/)']], $approve);
}

function releaseFiles($test, string $releaseId): array
{
    return ZipWriter::read($test->storage->read(WebsiteRelease::query()->findOrFail($releaseId)->storage_key));
}

it('stays hidden when the feature is off', function (): void {
    config(['features.website' => false]);
    $this->getJson($this->s['base'])->assertNotFound();
});

it('keeps page revisions and publishes only the approved one', function (): void {
    $page = wsPage($this, $this->s, '/', 'Home', [['type' => 'hero', 'heading' => 'First words']]);
    $this->patchJson("{$this->s['url']}/pages/{$page}", ['sections' => [['type' => 'hero', 'heading' => 'Second words']]])->assertOk()
        ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.unapproved_changes', true);
    // Saving the same content doesn't create another revision.
    $this->patchJson("{$this->s['url']}/pages/{$page}", ['sections' => [['type' => 'hero', 'heading' => 'Second words']]])->assertOk();

    $detail = $this->getJson("{$this->s['url']}/pages/{$page}")->assertOk()->json('data');
    expect($detail['revisions'])->toHaveCount(2)->and($detail['revision']['sections'][0]['heading'])->toBe('Second words');

    $release = $this->postJson("{$this->s['url']}/releases")->assertCreated()->assertJsonPath('data.status', 'ready')->json('data.id');
    expect(releaseFiles($this, $release)['index.html'])->toContain('First words')->not->toContain('Second words');

    $first = collect($detail['revisions'])->firstWhere('number', 1)['id'];
    $this->postJson("{$this->s['url']}/pages/{$page}/revisions/{$first}/restore")->assertOk();
    expect($this->getJson("{$this->s['url']}/pages/{$page}")->json('data.revisions'))->toHaveCount(3);
});

it('accepts only known blocks, safe links and this workspace\'s images', function (): void {
    $this->postJson("{$this->s['url']}/pages", ['path' => '/', 'title' => 'Home', 'sections' => [
        ['type' => 'cta', 'heading' => 'Go', 'button_label' => 'Click', 'button_href' => 'javascript:alert(1)'],
        ['type' => 'script', 'code' => 'alert(1)'],
    ]])->assertUnprocessable()->assertJsonValidationErrors(['sections.0.button_href', 'sections.1'], 'error.details.fields');

    [, $other] = orgOwner(name: 'Elsewhere');
    $foreign = readyMedia($this, $other, pngBytes(), 'image/png');
    $this->postJson("{$this->s['url']}/pages", ['path' => '/', 'title' => 'Home', 'sections' => [['type' => 'image', 'image_id' => $foreign]]])
        ->assertUnprocessable()->assertJsonValidationErrors(['sections.0.image_id'], 'error.details.fields');

    $this->postJson("{$this->s['url']}/pages", ['path' => '/About Us', 'title' => 'About'])->assertUnprocessable();
});

it('escapes everything editors write and ships pages without scripts', function (): void {
    $page = wsPage($this, $this->s, '/', 'Home', [
        ['type' => 'hero', 'heading' => '<script>alert(1)</script> Fresh "coffee"'],
        ['type' => 'text', 'heading' => '', 'body' => '<img src=x onerror=alert(1)> [bad](javascript:alert(1)) [good](/)'],
    ]);
    $html = $this->getJson("{$this->s['url']}/pages/{$page}/preview")->assertOk()->json('data.html');
    expect($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')->not->toContain('<script>alert')
        ->not->toContain('<img src=x')->not->toContain('href="javascript')->toContain('<a href="/">good</a>');

    $release = $this->postJson("{$this->s['url']}/releases")->assertCreated()->json('data.id');
    $index = releaseFiles($this, $release)['index.html'];
    expect($index)->toContain('Content-Security-Policy')->toContain('default-src &apos;none&apos;')
        ->and(preg_match_all('/<script(?![^>]*application\/ld\+json)/', $index))->toBe(0);
});

it('lets contributors draft and submit, and only publishers approve', function (): void {
    $writer = addMember($this->s['ws'], ['contributor']);
    $this->actingAs($writer);
    $page = $this->postJson("{$this->s['url']}/pages", ['path' => '/', 'title' => 'Home', 'sections' => [['type' => 'hero', 'heading' => 'Hello']]])->assertCreated()->json('data.id');
    $this->postJson("{$this->s['url']}/pages/{$page}/submit")->assertOk()->assertJsonPath('data.status', 'in_review');
    $this->postJson("{$this->s['url']}/pages/{$page}/review", ['decision' => 'approve'])->assertForbidden();
    $this->postJson("{$this->s['url']}/releases")->assertForbidden();
    Notification::assertSentTo($this->s['owner'], WebsiteNotification::class);

    $this->actingAs($this->s['owner']);
    $this->postJson("{$this->s['url']}/pages/{$page}/review", ['decision' => 'request_changes'])->assertUnprocessable();
    $this->postJson("{$this->s['url']}/pages/{$page}/review", ['decision' => 'request_changes', 'note' => 'Add opening hours'])->assertOk()
        ->assertJsonPath('data.status', 'changes_requested');
    Notification::assertSentTo($writer, WebsiteNotification::class);
    $this->postJson("{$this->s['url']}/pages/{$page}/review", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');
    $this->postJson("{$this->s['url']}/pages/{$page}/submit")->assertConflict(); // nothing new to review

    $viewer = addMember($this->s['ws'], ['viewer']);
    $this->actingAs($viewer)->getJson($this->s['base'])->assertForbidden();
});

it('blocks releases until the inspector finds no errors', function (): void {
    $this->postJson("{$this->s['url']}/releases")->assertUnprocessable()->assertJsonPath('error.code', 'website.release_blocked')
        ->assertJsonPath('error.details.findings.0.code', 'nothing_approved');

    wsHome($this, $this->s); // links to /about, which isn't approved yet
    about($this, $this->s, approve: false);
    $codes = fn () => collect($this->postJson("{$this->s['url']}/releases")->assertUnprocessable()->json('error.details.findings'))->pluck('code')->all();
    expect($codes())->toContain('broken_link');

    // Draft inspection sees the unapproved page, so the link is fine there.
    $draft = collect($this->getJson("{$this->s['url']}/inspection")->assertOk()->json('data.findings'))->pluck('code');
    expect($draft)->not->toContain('broken_link');

    $about = collect($this->getJson($this->s['url'])->json('data.pages'))->firstWhere('path', '/about')['id'];
    $this->postJson("{$this->s['url']}/pages/{$about}/review", ['decision' => 'approve'])->assertOk();

    $image = readyMedia($this, $this->s['ws'], pngBytes(), 'image/png');
    $this->patchJson("{$this->s['url']}/pages/{$about}", ['sections' => [['type' => 'image', 'image_id' => $image], ['type' => 'text', 'heading' => '', 'body' => 'Opening hours: [to confirm]']]])->assertOk();
    $this->postJson("{$this->s['url']}/pages/{$about}/review", ['decision' => 'approve'])->assertOk();
    expect($codes())->toContain('image_alt_missing')->toContain('unconfirmed');

    MediaAsset::query()->whereKey($image)->update(['alt_text' => 'Our roaster in the morning light']);
    $this->patchJson("{$this->s['url']}/pages/{$about}", ['sections' => [['type' => 'image', 'image_id' => $image], ['type' => 'text', 'heading' => '', 'body' => 'Open 8am to 4pm.']]])->assertOk();
    $this->postJson("{$this->s['url']}/pages/{$about}/review", ['decision' => 'approve'])->assertOk();

    $this->patchJson($this->s['url'], ['theme' => ['text' => '#EEEEEE', 'background' => '#FFFFFF']])->assertOk();
    expect($codes())->toContain('contrast_text');
    $this->patchJson($this->s['url'], ['theme' => ['text' => '#1F2933']])->assertOk();
    $this->patchJson($this->s['url'], ['theme' => ['primary' => 'teal']])->assertUnprocessable();

    $release = $this->postJson("{$this->s['url']}/releases")->assertCreated()->json('data.id');
    $files = releaseFiles($this, $release);
    expect(array_keys($files))->toContain("assets/media/{$image}.png");
});

it('builds an immutable static release and serves it on the simulated host', function (): void {
    wsHome($this, $this->s);
    about($this, $this->s);
    $this->postJson("{$this->s['url']}/redirects", ['from_path' => '/story', 'to' => '/about'])->assertCreated();

    $release = $this->postJson("{$this->s['url']}/releases", ['note' => 'Launch'])->assertCreated()
        ->assertJsonPath('data.status', 'ready')->assertJsonPath('data.live', true)->assertJsonPath('data.number', 1)->json('data');
    $stored = WebsiteRelease::query()->findOrFail($release['id']);
    $zip = $this->storage->read($stored->storage_key);
    expect(hash('sha256', $zip))->toBe($release['checksum_sha256'])
        ->and(array_column($stored->manifest, 'path'))->toContain('index.html', 'about/index.html', '404.html', 'sitemap.xml', 'robots.txt', 'assets/site.css', '_redirects');

    $files = ZipWriter::read($zip);
    $slug = WebsiteProject::query()->findOrFail($this->s['project'])->slug;
    expect($files['sitemap.xml'])->toContain("/hosted/{$slug}/about")
        ->and($files['index.html'])->toContain('<h1>Coffee roasted this week</h1>')->toContain('<strong>Mondays</strong>')->toContain('rel="canonical"')
        ->and($files['robots.txt'])->toContain('Sitemap:');

    $this->get("/api/v1/hosted/{$slug}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertSee('Coffee roasted this week');
    $this->get("/api/v1/hosted/{$slug}/about")->assertOk()->assertSee('Who we are');
    $this->get("/api/v1/hosted/{$slug}/assets/site.css")->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
    $this->get("/api/v1/hosted/{$slug}/story")->assertStatus(301)->assertHeader('Location', "/api/v1/hosted/{$slug}/about");
    $this->get("/api/v1/hosted/{$slug}/missing")->assertNotFound()->assertSee('Page not found');
    $this->get("/api/v1/hosted/{$slug}/../../etc/passwd")->assertNotFound();
    expect(WebsiteReleaseEvent::query()->where('release_id', $release['id'])->pluck('type')->all())->toBe(['created', 'deployed']);
});

it('rolls back to an earlier release with a recorded reason', function (): void {
    $home = wsHome($this, $this->s, 'Version one');
    about($this, $this->s);
    $first = $this->postJson("{$this->s['url']}/releases")->assertCreated()->json('data.id');
    $this->patchJson("{$this->s['url']}/pages/{$home}", ['sections' => [['type' => 'hero', 'heading' => 'Version two']]])->assertOk();
    $this->postJson("{$this->s['url']}/pages/{$home}/review", ['decision' => 'approve'])->assertOk();
    $this->postJson("{$this->s['url']}/releases")->assertCreated();
    $slug = WebsiteProject::query()->findOrFail($this->s['project'])->slug;
    $this->get("/api/v1/hosted/{$slug}")->assertSee('Version two');

    $this->postJson("{$this->s['url']}/releases/{$first}/rollback", [])->assertUnprocessable();
    $this->postJson("{$this->s['url']}/releases/{$first}/rollback", ['reason' => 'Typo in the new headline'])->assertOk()->assertJsonPath('data.live_release.number', 1);
    $this->get("/api/v1/hosted/{$slug}")->assertSee('Version one');
    $this->postJson("{$this->s['url']}/releases/{$first}/rollback", ['reason' => 'Again'])->assertConflict();

    $event = WebsiteReleaseEvent::query()->where('type', 'rolled_back')->firstOrFail();
    expect($event->reason)->toBe('Typo in the new headline')->and($event->actor_id)->toBe($this->s['owner']->id)
        ->and(WebsiteRelease::query()->count())->toBe(2);
});

it('adds a redirect when a published page moves', function (): void {
    wsHome($this, $this->s);
    $about = about($this, $this->s);
    $this->postJson("{$this->s['url']}/releases")->assertCreated();
    $this->patchJson("{$this->s['url']}/pages/{$about}", ['path' => '/our-story'])->assertOk();
    $redirect = $this->getJson($this->s['url'])->json('data.redirects.0');
    expect($redirect['from_path'])->toBe('/about')->and($redirect['to'])->toBe('/our-story')->and($redirect['status_code'])->toBe(301);
});

it('takes form submissions with consent, drops bots and keeps the data private', function (): void {
    $form = $this->postJson("{$this->s['url']}/forms", ['name' => 'Contact', 'consent_text' => 'I agree that Northwind may reply by email.', 'fields' => [
        ['key' => 'name', 'label' => 'Your name', 'type' => 'text', 'required' => true],
        ['key' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true],
        ['key' => 'message', 'label' => 'Message', 'type' => 'textarea', 'required' => false],
    ]])->assertCreated()->json('data.id');
    $this->postJson("{$this->s['url']}/forms", ['name' => 'Bad', 'fields' => [['key' => 'website', 'label' => 'x', 'type' => 'text']]])->assertUnprocessable();
    wsPage($this, $this->s, '/', 'Home', [['type' => 'hero', 'heading' => 'Hi'], ['type' => 'form', 'heading' => 'Write to us', 'form_id' => $form]]);

    $endpoint = "/api/v1/website-forms/{$form}/submissions";
    $this->post($endpoint, ['name' => 'Sam', 'email' => 'sam@example.com', 'consent' => 'yes'])->assertNotFound(); // nothing is live yet

    $release = $this->postJson("{$this->s['url']}/releases")->assertCreated()->json('data.id');
    expect(releaseFiles($this, $release)['index.html'])->toContain('action="http://localhost')->toContain('name="website"')->toContain('I agree that Northwind');

    $this->post($endpoint, ['name' => 'Sam', 'email' => 'not-an-email', 'consent' => 'yes'])->assertStatus(422)->assertSee('valid email');
    $this->post($endpoint, ['name' => 'Sam', 'email' => 'sam@example.com'])->assertStatus(422)->assertSee('consent');
    $this->post($endpoint, ['name' => 'Bot', 'email' => 'bot@example.com', 'consent' => 'yes', 'website' => 'http://spam.example'])->assertOk();
    $this->post($endpoint, ['name' => '=HYPERLINK("http://x")', 'email' => 'sam@example.com', 'message' => 'Do you deliver?', 'consent' => 'yes'])->assertOk()->assertSee('Thanks, your message was sent.');
    $this->post($endpoint, ['name' => 'Spammer', 'email' => 's@example.com', 'consent' => 'yes', 'message' => 'http://a http://b http://c http://d'])->assertOk();

    expect(WebsiteFormSubmission::query()->count())->toBe(2)
        ->and(WebsiteFormSubmission::query()->where('status', 'spam')->count())->toBe(1)
        ->and(DB::table('website_form_submissions')->value('data'))->not->toContain('sam@example.com'); // encrypted at rest

    $rows = $this->getJson("{$this->s['url']}/forms/{$form}/submissions")->assertOk()->json('data');
    expect($rows)->toHaveCount(1)->and($rows[0]['data']['email'])->toBe('sam@example.com')->and($rows[0]['consent_text'])->toBe('I agree that Northwind may reply by email.');
    $csv = $this->get("{$this->s['url']}/forms/{$form}/submissions/export")->assertOk()->getContent();
    expect($csv)->toContain('"\'=HYPERLINK(""http://x"")"');

    $writer = addMember($this->s['ws'], ['contributor']);
    $this->actingAs($writer)->getJson("{$this->s['url']}/forms/{$form}/submissions")->assertForbidden();
    $this->actingAs($this->s['owner'])->deleteJson("{$this->s['url']}/forms/{$form}")->assertConflict();
});

it('verifies domain ownership through DNS before attaching it', function (): void {
    $dns = new class implements TxtResolver
    {
        /** @var array<string, list<string>> */
        public array $records = [];

        public function txt(string $name): array
        {
            return $this->records[$name] ?? [];
        }
    };
    app()->instance(TxtResolver::class, $dns);

    $this->postJson("{$this->s['url']}/domains", ['hostname' => 'not a domain'])->assertUnprocessable();
    $domain = $this->postJson("{$this->s['url']}/domains", ['hostname' => 'WWW.Northwind.example'])->assertCreated()
        ->assertJsonPath('data.hostname', 'www.northwind.example')->assertJsonPath('data.status', 'pending')->json('data');
    $txt = collect($domain['records'])->firstWhere('type', 'TXT');
    expect($txt['name'])->toBe('_autocanvas.www.northwind.example')->and($txt['value'])->toStartWith('autocanvas-verify=');

    $this->postJson("{$this->s['url']}/domains/{$domain['id']}/verify")->assertOk()->assertJsonPath('data.status', 'failed');
    $dns->records[$txt['name']] = [$txt['value']];
    $this->postJson("{$this->s['url']}/domains/{$domain['id']}/verify")->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.ssl_status', 'issued')
        ->assertJsonPath('data.records', []);

    // Domains are globally unique.
    [$other, $ws2] = orgOwner(name: 'Rival');
    $this->actingAs($other);
    $p2 = $this->postJson("/api/v1/workspaces/{$ws2->id}/websites", ['name' => 'Rival', 'site_type' => 'business'])->json('data.id');
    $this->postJson("/api/v1/workspaces/{$ws2->id}/websites/{$p2}/domains", ['hostname' => 'www.northwind.example'])->assertConflict();

    // Codes expire.
    $this->actingAs($this->s['owner']);
    $late = $this->postJson("{$this->s['url']}/domains", ['hostname' => 'shop.northwind.example'])->assertCreated()->json('data.id');
    WebsiteDomain::query()->whereKey($late)->update(['token_expires_at' => now()->subHour()]);
    $this->postJson("{$this->s['url']}/domains/{$late}/verify")->assertConflict()->assertJsonPath('error.code', 'website.token_expired');
    $this->postJson("{$this->s['url']}/domains/{$late}/token")->assertOk();

    // Contributors never see verification codes.
    $writer = addMember($this->s['ws'], ['contributor']);
    expect($this->actingAs($writer)->getJson($this->s['url'])->assertOk()->json('data.domains'))->toBe([]);
});

it('deploys to Netlify as a zip, waits for it to be ready and restores on rollback', function (): void {
    Http::fake([
        'api.netlify.com/api/v1/sites' => Http::response(['id' => 'site-123', 'ssl_url' => 'https://autocanvas-northwind.netlify.app'], 201),
        'api.netlify.com/api/v1/sites/site-123/deploys' => Http::sequence()
            ->push(['id' => 'dep-1', 'state' => 'uploaded', 'deploy_ssl_url' => 'https://dep-1--site.netlify.app'])
            ->push(['id' => 'dep-2', 'state' => 'ready', 'deploy_ssl_url' => 'https://dep-2--site.netlify.app']),
        'api.netlify.com/api/v1/deploys/dep-1' => Http::response(['id' => 'dep-1', 'state' => 'ready', 'deploy_ssl_url' => 'https://dep-1--site.netlify.app']),
        'api.netlify.com/api/v1/sites/site-123/deploys/dep-1/restore' => Http::response(['id' => 'dep-1', 'state' => 'ready']),
    ]);
    $this->postJson("{$this->s['url']}/hosting", ['provider' => 'netlify'])->assertUnprocessable()->assertJsonPath('error.code', 'website.token_missing');
    $this->postJson("{$this->s['url']}/hosting", ['provider' => 'netlify', 'access_token' => 'nfp_secret_token'])->assertOk()
        ->assertJsonPath('data.hosting.site_id', 'site-123')->assertJsonPath('data.hosting.staging_url', 'https://autocanvas-northwind.netlify.app');
    expect(DB::table('website_projects')->value('encrypted_hosting_token'))->not->toContain('nfp_secret_token');

    $home = wsHome($this, $this->s, 'Version one');
    about($this, $this->s);
    // The first poll finds the deploy still processing; with the sync queue the job stops there.
    $first = $this->postJson("{$this->s['url']}/releases")->assertCreated()->json('data.id');
    expect(WebsiteRelease::query()->findOrFail($first)->status)->toBe('deploying');
    (new DeployWebsiteRelease($first))->handle(app(Releases::class));
    expect(WebsiteRelease::query()->findOrFail($first)->status)->toBe('ready');

    $files = releaseFiles($this, $first);
    expect($files['index.html'])->toContain('href="/about"')->toContain('https://autocanvas-northwind.netlify.app/');

    $this->patchJson("{$this->s['url']}/pages/{$home}", ['sections' => [['type' => 'hero', 'heading' => 'Version two']]])->assertOk();
    $this->postJson("{$this->s['url']}/pages/{$home}/review", ['decision' => 'approve'])->assertOk();
    $this->postJson("{$this->s['url']}/releases")->assertCreated()->assertJsonPath('data.status', 'ready');
    $this->postJson("{$this->s['url']}/releases/{$first}/rollback", ['reason' => 'Bad copy'])->assertOk();

    Http::assertSent(fn (HttpRequest $r): bool => str_ends_with($r->url(), '/sites/site-123/deploys') && $r->hasHeader('Content-Type', 'application/zip')
        && $r->hasHeader('Authorization', 'Bearer nfp_secret_token') && str_starts_with($r->body(), "PK\x03\x04"));
    Http::assertSent(fn (HttpRequest $r): bool => str_ends_with($r->url(), '/deploys/dep-1/restore'));
});

it('explains when Netlify rejects the token', function (): void {
    Http::fake(['api.netlify.com/*' => Http::response(['code' => 401, 'message' => 'Access Denied'], 401)]);
    $this->postJson("{$this->s['url']}/hosting", ['provider' => 'netlify', 'access_token' => 'nfp_wrong'])->assertUnprocessable()
        ->assertJsonPath('error.code', 'website.token_rejected');
});

it('turns an AI site plan into draft pages that still need checking', function (): void {
    $brand = approvedBrand($this, $this->s['ws']);
    $job = $this->postJson("/api/v1/workspaces/{$this->s['ws']->id}/ai/generations", [
        'task_type' => 'site_plan', 'brand_id' => $brand, 'instructions' => 'A site for a small coffee roaster', 'provider' => 'simulated', 'billing_mode' => 'auto', 'variants' => 1,
    ])->assertSuccessful()->json('data.id');
    $output = $this->getJson("/api/v1/workspaces/{$this->s['ws']->id}/ai/generations/{$job}")->assertOk()->json('data.outputs.0.id');

    $this->postJson("{$this->s['url']}/pages", ['path' => '/about', 'title' => 'Existing about'])->assertCreated();
    $this->postJson("{$this->s['url']}/plan", ['output_id' => $output])->assertOk()
        ->assertJsonPath('data.created', ['/', '/contact'])->assertJsonPath('data.skipped', ['/about']);

    $pages = collect($this->getJson($this->s['url'])->json('data.pages'));
    expect($pages->pluck('status')->unique()->all())->toBe(['draft']);
    $home = $this->getJson("{$this->s['url']}/pages/".$pages->firstWhere('path', '/')['id'])->json('data.revision');
    expect($home['sections'][0]['cta_href'])->toBe('/contact')->and($home['note'])->toContain('Check every fact');

    foreach ($pages as $p) {
        $this->postJson("{$this->s['url']}/pages/{$p['id']}/review", ['decision' => 'approve'])->assertOk();
    }
    $codes = collect($this->postJson("{$this->s['url']}/releases")->assertUnprocessable()->json('error.details.findings'))->pluck('code');
    expect($codes)->toContain('unconfirmed');

    // Outputs from other workspaces or other tasks can't be applied.
    [$rival, $ws2] = orgOwner(name: 'Rival');
    $this->actingAs($rival);
    $p2 = $this->postJson("/api/v1/workspaces/{$ws2->id}/websites", ['name' => 'Rival', 'site_type' => 'business'])->json('data.id');
    $this->postJson("/api/v1/workspaces/{$ws2->id}/websites/{$p2}/plan", ['output_id' => $output])->assertNotFound();
});

it('checks the live site and warns when it goes down', function (): void {
    wsHome($this, $this->s);
    about($this, $this->s);
    $this->postJson("{$this->s['url']}/releases")->assertCreated();
    $this->postJson("{$this->s['url']}/health")->assertOk()->assertJsonPath('data.health.status', 'ok');

    $release = WebsiteRelease::query()->firstOrFail();
    $this->storage->delete([$release->storage_key]);
    $this->postJson("{$this->s['url']}/health")->assertOk()->assertJsonPath('data.health.status', 'down');
    Notification::assertSentTo($this->s['owner'], WebsiteNotification::class);
});

it('emits full SEO, AEO & GEO output including twitter cards, BreadcrumbList, AI robots.txt and llms.txt', function (): void {
    $home = wsHome($this, $this->s, 'Northwind Studio');
    $this->patchJson("{$this->s['url']}/pages/{$home}", [
        'seo' => ['description' => 'Northwind builds calm tools for modern teams.'],
        'sections' => [
            ['type' => 'hero', 'heading' => 'Northwind Studio'],
            ['type' => 'faq', 'heading' => 'FAQ', 'items' => [['question' => 'What does Northwind do?', 'answer' => 'We build calm software.']]],
        ],
    ])->assertOk();
    $this->postJson("{$this->s['url']}/pages/{$home}/review", ['decision' => 'approve'])->assertOk();
    about($this, $this->s);

    $codes = collect($this->getJson("{$this->s['url']}/inspection?source=release")->assertOk()->json('data.findings'))->pluck('code');
    expect($codes)->toContain('og_image_missing')->toContain('aeo_faq_ready');

    $releaseId = $this->postJson("{$this->s['url']}/releases")->assertCreated()->json('data.id');
    $files = releaseFiles($this, $releaseId);

    expect($files)->toHaveKeys(['index.html', 'about/index.html', 'sitemap.xml', 'robots.txt', 'llms.txt']);
    expect($files['index.html'])
        ->toContain('og:site_name')
        ->toContain('og:locale')
        ->toContain('twitter:card')
        ->toContain('FAQPage');
    expect($files['robots.txt'])
        ->toContain('GPTBot')
        ->toContain('OAI-SearchBot')
        ->toContain('ClaudeBot')
        ->toContain('PerplexityBot');
    expect($files['llms.txt'])
        ->toContain('# Northwind')
        ->toContain('## Pages')
        ->toContain('What does Northwind do?');
});
