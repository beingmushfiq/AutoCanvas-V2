<?php

declare(strict_types=1);

namespace App\Modules\Demo\Application;

use App\Modules\Billing\Domain\Subscription;
use App\Modules\Brands\Application\BrandService;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Content\Application\ContentService;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Content\Domain\ContentStatus;
use App\Modules\Crm\Application\CrmService;
use App\Modules\Crm\Domain\CrmContact;
use App\Modules\Crm\Domain\CrmDeal;
use App\Modules\Crm\Domain\CrmTimelineEvent;
use App\Modules\Feed\Application\FeedEntry;
use App\Modules\Feed\Application\FeedIngestor;
use App\Modules\Feed\Domain\FeedSource;
use App\Modules\Identity\Domain\User;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\Inbox\Domain\InboxMessage;
use App\Modules\Publishing\Application\PublishingService;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\SocialConnections\Application\ConnectionAuthorizer;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Application\WorkspaceContext;
use App\Modules\Tenancy\Domain\Workspace;
use App\Modules\Tenancy\Domain\WorkspaceMembership;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fills a workspace with a fictional coffee brand, "Dhaka Roasters", so the product can be shown with
 * something in it: two brands, a simulated (test network) connection, a month of posts, open inbox
 * conversations, CRM contacts and deals, and a followed news source for Social Hub. Everything goes through the same services the API uses, so
 * the records obey the app's own rules; only past publishing outcomes are written directly, because
 * nothing can be scheduled in the past.
 *
 * Every name, message and number here is invented. Accounts are on the clearly labelled test
 * network; nothing touches a real provider. Used by the local seeder (and later the demo sandbox).
 */
final class DemoWorkspaceBuilder
{
    public function __construct(
        private readonly BrandService $brands,
        private readonly ContentService $content,
        private readonly PublishingService $publishing,
        private readonly ConnectionAuthorizer $connections,
        private readonly CrmService $crm,
        private readonly FeedIngestor $feeds,
    ) {}

    public function build(Workspace $workspace, User $owner): void
    {
        $workspace->update(['timezone' => 'Asia/Dhaka', 'currency' => 'BDT', 'allow_self_approval' => true]);
        $this->subscribe($workspace);
        $ctx = $this->context($workspace, $owner);

        $roasters = $this->brands->create($ctx, [
            'name' => 'Dhaka Roasters', 'category' => 'Food & drink', 'website_url' => 'https://dhakaroasters.example',
            'description' => 'Specialty coffee roasted in small batches in Gulshan, with cafés in Gulshan and Dhanmondi.',
            'primary_locale' => 'en', 'timezone' => 'Asia/Dhaka',
        ]);
        $this->approveProfile($ctx, $roasters, [
            'positioning' => 'Small-batch specialty coffee roasted in Gulshan, served in our two Dhaka cafés and sold as whole beans.',
            'mission' => 'Make great coffee an everyday thing in Dhaka, roasted fresh every week.',
            'goals' => ['Fill the Dhanmondi café on weekday mornings', 'Grow whole-bean sales', 'Win office catering contracts'],
            'audience_summary' => 'Young professionals and students in Gulshan, Banani and Dhanmondi who care where their coffee comes from.',
            'colors' => ['primary' => '#3B2416', 'secondary' => '#F4EBDD', 'accent' => '#C8742B'],
            'fonts' => ['heading' => 'Geist', 'body' => 'Geist'],
            'location' => ['country' => 'Bangladesh', 'region' => 'Dhaka', 'city' => 'Dhaka'],
            'voice' => [
                'tone' => ['Warm', 'Knowledgeable', 'Unpretentious'],
                'guidelines' => 'Talk like a friendly barista: specific about the coffee, never snobbish. Short sentences. Bangla or English, never mixed in one sentence.',
                'preferred_terms' => ['roasted this week', 'single origin', 'whole beans'],
                'avoided_terms' => ['best in Bangladesh', 'guaranteed'],
                'example_phrases' => ['Roasted on Tuesday, in your cup by Thursday.'],
            ],
            'audiences' => [
                ['name' => 'Morning regulars', 'description' => 'Office workers who stop in before work.', 'needs' => ['Fast service', 'Consistent flat white']],
                ['name' => 'Home brewers', 'description' => 'People who buy beans and brew at home.', 'needs' => ['Fresh beans', 'Brewing tips']],
            ],
            'content_pillars' => [
                ['name' => 'Behind the roast', 'description' => 'How and when we roast, and where the beans come from.'],
                ['name' => 'Café life', 'description' => 'Regulars, new menu items and opening hours.'],
                ['name' => 'Brew at home', 'description' => 'Classes and tips for home brewers.'],
            ],
        ]);
        $this->brands->create($ctx, [
            'name' => 'Padma Textiles', 'category' => 'Fashion', 'website_url' => 'https://padmatextiles.example',
            'description' => 'Handwoven jamdani and cotton sarees from Narayanganj.',
            'primary_locale' => 'bn', 'timezone' => 'Asia/Dhaka',
        ]);

        [$page, $profile] = $this->connect($ctx, $owner, $roasters);
        $this->posts($ctx, $roasters, $page, $profile);
        $this->inbox($workspace, $roasters, $page);
        $this->customers($workspace, $roasters, $owner);
        $this->news($workspace, $roasters);
    }

    /**
     * Saves and approves a brand profile, as an editor would in the brand page.
     *
     * @param  array<string, mixed>  $profile
     */
    private function approveProfile(WorkspaceContext $ctx, Brand $brand, array $profile): void
    {
        $draft = $this->brands->saveDraft($ctx, $brand, 1, $profile, 'First profile');
        $this->brands->approveDraft($ctx, $brand, $draft->revision);
    }

    private function subscribe(Workspace $workspace): void
    {
        Subscription::query()->updateOrCreate(['workspace_id' => $workspace->id], [
            'plan_key' => 'pro', 'interval' => 'month', 'status' => 'active', 'gateway' => 'simulated',
            'gateway_customer_id' => 'sim_cus_demo_'.substr($workspace->id, 0, 8), 'gateway_subscription_id' => 'sim_sub_demo_'.Str::random(10),
            'current_period_start' => now(), 'current_period_end' => now()->addMonth(),
        ]);
    }

    private function context(Workspace $workspace, User $owner): WorkspaceContext
    {
        $membership = WorkspaceMembership::query()->where('workspace_id', $workspace->id)->where('user_id', $owner->id)->firstOrFail();

        return new WorkspaceContext($workspace, $membership, $owner);
    }

    /**
     * Runs the real OAuth flow against the simulated test network and names its two accounts after
     * the brand.
     *
     * @return array{0: SocialAccount, 1: SocialAccount}
     */
    private function connect(WorkspaceContext $ctx, User $owner, Brand $brand): array
    {
        $start = $this->connections->start($ctx, 'test_network', $brand->id);
        parse_str((string) parse_url($start['authorization_url'], PHP_URL_QUERY), $query);
        $state = $query['state'] ?? null;
        $challenge = $query['code_challenge'] ?? null;
        if (! is_string($state) || ! is_string($challenge)) {
            throw new RuntimeException('The test network authorization URL is missing its state or PKCE challenge.');
        }
        // The test network's consent page answers with a code that carries the scenario and challenge.
        $this->connections->complete($owner, 'test_network', ['state' => $state, 'code' => 'tn.full.'.$challenge]);

        $accounts = SocialAccount::query()->where('workspace_id', $ctx->workspace->id)->get()->keyBy('display_name');
        $page = $accounts['Test Business Page'] ?? throw new RuntimeException('The test network did not return its business page.');
        $profile = $accounts['Test Creator Profile'] ?? throw new RuntimeException('The test network did not return its creator profile.');
        $page->update(['display_name' => 'Dhaka Roasters', 'username' => 'dhakaroasters']);
        $profile->update(['display_name' => 'Dhaka Roasters Café', 'username' => 'dhakaroasters.cafe']);

        return [$page, $profile];
    }

    private function posts(WorkspaceContext $ctx, Brand $brand, SocialAccount $page, SocialAccount $profile): void
    {
        $today = CarbonImmutable::now('Asia/Dhaka')->startOfDay();
        // [title, text, day offset from today, local time, accounts, state]
        $posts = [
            ['Winter blend launch', 'Our winter blend is here: Sylhet-grown beans with notes of jaggery and orange peel. In both cafés from today.', -9, '10:00', [$page, $profile], 'published'],
            ['Behind the roast', 'Every batch is roasted on Tuesday and in your cup by Thursday. Here is what happens in between.', -6, '18:30', [$page], 'published'],
            ['Dhanmondi opening hours', 'From this week our Dhanmondi café opens at 7:30 am, so your coffee is ready before the traffic is.', -3, '08:00', [$page, $profile], 'published'],
            ['Cold brew is back', 'Cold brew is back on the menu: steeped for 18 hours, served over ice. Gulshan and Dhanmondi.', -1, '15:00', [$profile], 'published'],
            ['Weekend pour-over class', 'Learn to brew a perfect pour-over at home. Saturday 11 am at our Gulshan café. Ten seats only.', 1, '11:00', [$page, $profile], 'scheduled'],
            ['Customer of the week', 'Meet Nusrat, who has ordered the same flat white every morning for two years. Thank you, Nusrat!', 3, '12:30', [$profile], 'scheduled'],
            ['Single origin: Bandarban', 'New single origin from the hills of Bandarban: bright, floral and roasted light. Limited bags.', 6, '10:00', [$page], 'scheduled'],
            ['Holiday gift boxes', 'Gift boxes for the holidays: two bags of beans, a ceramic cup and a handwritten note. Order in store.', 9, '17:00', [$page, $profile], 'scheduled'],
            ['February menu preview', 'A first look at next month\'s menu. Tell us which drink you want to see back.', 14, '19:00', [$page], 'draft'],
        ];

        foreach ($posts as $i => [$title, $text, $offset, $time, $accounts, $state]) {
            $item = $this->content->create($ctx, [
                'brand_id' => $brand->id, 'title' => $title, 'text' => $text,
                'destinations' => array_map(fn (SocialAccount $a): array => ['social_account_id' => $a->id], $accounts),
            ]);
            if ($state === 'draft') {
                continue;
            }
            $item = $this->content->approve($ctx, $item, (string) $item->current_version_id, null);

            // Past posts are scheduled a minute ahead, then given their (simulated) published outcome.
            $at = $state === 'published' ? CarbonImmutable::now('Asia/Dhaka')->addMinutes(5 + $i) : $today->addDays($offset)->setTimeFromTimeString($time);
            $item = $this->publishing->schedule($ctx, $item, [
                'version_id' => (string) $item->current_version_id,
                'scheduled_local' => $at->format('Y-m-d\TH:i'),
                'timezone' => 'Asia/Dhaka',
            ]);

            if ($state === 'published') {
                $this->markPublished($item, $today->addDays($offset)->setTimeFromTimeString($time));
            }
        }
    }

    private function markPublished(ContentItem $item, CarbonImmutable $publishedAt): void
    {
        // Stored in UTC, like everything the publishing engine writes.
        $publishedAt = $publishedAt->utc();
        foreach ($item->destinations()->where('status', PublishingDestination::SCHEDULED)->get() as $destination) {
            $postId = 'tn_demo_'.Str::lower(Str::random(12));
            $destination->update([
                'status' => PublishingDestination::PUBLISHED,
                'scheduled_at' => $publishedAt,
                'published_at' => $publishedAt,
                'attempt_count' => 1,
                'provider_post_id' => $postId,
                'provider_url' => 'https://test-network.example/posts/'.$postId,
            ]);
        }
        $item->update(['status' => ContentStatus::PUBLISHED]);
    }

    private function inbox(Workspace $workspace, Brand $brand, SocialAccount $page): void
    {
        $now = CarbonImmutable::now();
        // [author, handle, post excerpt, messages [direction, author, body, minutes ago], status, unread]
        $threads = [
            ['Tanvir Ahmed', 'tanvir.a', 'Cold brew is back on the menu…', [['in', 'Tanvir Ahmed', 'Is the cold brew available at the Gulshan branch too, or only Dhanmondi?', 42]], 'open', true],
            ['Farhana Islam', 'farhana.islam', 'Weekend pour-over class…', [['in', 'Farhana Islam', 'Can I book two seats for the Saturday class? My sister wants to come.', 95]], 'open', true],
            ['Rafiq Hasan', 'rafiq_h', 'Winter blend launch…', [
                ['in', 'Rafiq Hasan', 'Do you sell the winter blend as whole beans? I grind at home.', 60 * 26],
                ['out', 'Dhaka Roasters', 'We do: 250 g and 500 g bags of whole beans in both cafés. We can grind them for you too.', 60 * 25],
                ['in', 'Rafiq Hasan', 'Perfect, I will pick up a 500 g bag this weekend. Thanks!', 60 * 24],
            ], 'done', false],
            ['Sadia Rahman', 'sadia.r', 'Dhanmondi opening hours…', [['in', 'Sadia Rahman', 'Love the earlier opening time! Will the Gulshan café open early as well?', 60 * 5]], 'open', false],
        ];

        foreach ($threads as $i => [$author, $handle, $excerpt, $messages, $status, $unread]) {
            $last = $now->subMinutes(min(array_column($messages, 3)));
            $conversation = InboxConversation::query()->create([
                'workspace_id' => $workspace->id, 'social_account_id' => $page->id, 'brand_id' => $brand->id,
                'external_id' => 'tn_demo_thread_'.$i, 'post_external_id' => 'tn_demo_post_'.$i, 'post_excerpt' => $excerpt,
                'author_name' => $author, 'author_handle' => $handle, 'status' => $status, 'unread' => $unread, 'last_message_at' => $last,
            ]);
            foreach ($messages as $j => [$direction, $name, $body, $ago]) {
                InboxMessage::query()->create([
                    'workspace_id' => $workspace->id, 'inbox_conversation_id' => $conversation->id, 'direction' => $direction,
                    'external_id' => "tn_demo_msg_{$i}_{$j}", 'author_name' => $name, 'body' => $body,
                    'status' => $direction === 'in' ? 'received' : 'sent', 'occurred_at' => $now->subMinutes($ago),
                ]);
            }
        }
    }

    private function customers(Workspace $workspace, Brand $brand, User $owner): void
    {
        $pipeline = $this->crm->ensureDefaultPipeline($workspace->id);
        $now = CarbonImmutable::now();
        // [name, email, phone, lifecycle, source, score, timeline [type, source, summary, hours ago]]
        $people = [
            ['Nusrat Jahan', 'nusrat.jahan@example.com', '+8801711000001', 'customer', 'whatsapp', 82, [
                ['form_submitted', 'website', 'Signed up for the newsletter on the website', 24 * 40],
                ['whatsapp_message', 'whatsapp', 'Asked about a monthly beans subscription', 24 * 3],
                ['note', 'manual', 'Regular at Gulshan. Interested in office catering.', 20],
            ]],
            ['Tanvir Ahmed', 'tanvir.ahmed@example.com', '+8801711000002', 'lead', 'social_comment', 35, [
                ['note', 'manual', 'Commented on the cold brew post asking about Gulshan', 1],
            ]],
            ['Farhana Islam', 'farhana.islam@example.com', '+8801711000003', 'prospect', 'social_comment', 58, [
                ['form_submitted', 'website', 'Asked for a quote for a 30-person office order', 24 * 6],
                ['call', 'manual', 'Call: wants weekly delivery to Banani office, sending a proposal', 24 * 2],
            ]],
            ['Rafiq Hasan', 'rafiq.hasan@example.com', null, 'customer', 'social_comment', 64, [
                ['note', 'manual', 'Buys whole beans; prefers the winter blend', 24],
            ]],
        ];

        $contacts = [];
        foreach ($people as [$name, $email, $phone, $lifecycle, $source, $score, $timeline]) {
            $contact = CrmContact::query()->create([
                'workspace_id' => $workspace->id, 'brand_id' => $brand->id, 'owner_id' => $owner->id, 'full_name' => $name,
                'email_normalized' => $email, 'phone_e164' => $phone, 'lifecycle' => $lifecycle, 'source' => $source,
                'score' => $score, 'consent_marketing' => $lifecycle === 'customer',
            ]);
            foreach ($timeline as [$type, $eventSource, $summary, $hoursAgo]) {
                CrmTimelineEvent::query()->create([
                    'workspace_id' => $workspace->id, 'contact_id' => $contact->id, 'type' => $type, 'source' => $eventSource,
                    'summary' => $summary, 'actor_id' => $eventSource === 'manual' ? $owner->id : null, 'occurred_at' => $now->subHours($hoursAgo),
                ]);
            }
            $contacts[$name] = $contact;
        }
        $contact = fn (string $name): CrmContact => $contacts[$name] ?? throw new RuntimeException("Demo contact {$name} was not created.");

        CrmDeal::query()->create([
            'workspace_id' => $workspace->id, 'brand_id' => $brand->id, 'pipeline_id' => $pipeline->id, 'contact_id' => $contact('Farhana Islam')->id,
            'owner_id' => $owner->id, 'title' => 'Banani office: weekly coffee delivery', 'stage_key' => 'proposal',
            'amount_minor' => 4500000, 'currency' => 'BDT', 'status' => 'open', 'expected_close_on' => $now->addDays(10)->toDateString(),
        ]);
        CrmDeal::query()->create([
            'workspace_id' => $workspace->id, 'brand_id' => $brand->id, 'pipeline_id' => $pipeline->id, 'contact_id' => $contact('Nusrat Jahan')->id,
            'owner_id' => $owner->id, 'title' => 'Gulshan office catering trial', 'stage_key' => 'qualified',
            'amount_minor' => 1800000, 'currency' => 'BDT', 'status' => 'open', 'expected_close_on' => $now->addDays(21)->toDateString(),
        ]);
    }

    /** A followed (fictional) trade publication with stored items, so Social Hub has something to read. */
    private function news(Workspace $workspace, Brand $brand): void
    {
        $source = FeedSource::query()->create([
            'workspace_id' => $workspace->id, 'kind' => 'rss', 'brand_id' => $brand->id,
            'url' => 'https://dhaka-cafe-journal.example/feed.xml', 'url_hash' => hash('sha256', 'demo-dhaka-cafe-journal-'.$workspace->id),
            'title' => 'Dhaka Café Journal', 'last_fetched_at' => now(), 'last_success_at' => now(), 'next_fetch_at' => now()->addHour(),
        ]);
        // [title, text, hours ago, topics]
        $stories = [
            ['Specialty coffee shops double in Gulshan and Banani', 'A walk through the new cafés opening along Gulshan Avenue, and why their owners are betting on single-origin beans.', 3, ['Cafés']],
            ['Bandarban growers try lighter roasts for export', 'Hill farmers are working with Dhaka roasters on lighter profiles that bring out the beans\' floral notes.', 9, ['Sourcing']],
            ['Winter menus: what Dhaka cafés are serving this season', 'Jaggery lattes, date syrups and spiced cold brew lead this year\'s winter specials.', 27, ['Menus']],
            ['Compostable cups reach Bangladeshi suppliers', 'Two Narayanganj packaging firms now make plant-based cups at prices small cafés can manage.', 52, ['Packaging']],
            ['Why cafés are moving their orders to WhatsApp', 'Owners say customers prefer messaging to calling, and pre-orders cut morning queues.', 75, ['Business']],
            ['Barista championship heats announced for February', 'Regional heats run in Dhaka, Chattogram and Sylhet before the national final in March.', 120, ['Events']],
        ];
        $entries = [];
        foreach ($stories as $n => [$title, $text, $hoursAgo, $topics]) {
            $entries[] = new FeedEntry(
                externalId: 'demo-dcj-'.$n,
                url: 'https://dhaka-cafe-journal.example/stories/'.Str::slug($title),
                title: $title, text: $text, author: 'Dhaka Café Journal',
                publishedAt: now()->subHours($hoursAgo), topics: $topics,
            );
        }
        $this->feeds->store($source, $entries);
    }
}
