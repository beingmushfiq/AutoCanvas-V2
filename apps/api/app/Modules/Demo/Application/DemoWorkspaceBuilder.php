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

    private DemoContent $story;

    public function build(Workspace $workspace, User $owner, string $locale = 'en'): void
    {
        $this->story = new DemoContent($locale);
        $workspace->update(['timezone' => 'Asia/Dhaka', 'currency' => 'BDT', 'allow_self_approval' => true]);
        $this->subscribe($workspace);
        $ctx = $this->context($workspace, $owner);

        $roasters = $this->brands->create($ctx, [
            'name' => 'Dhaka Roasters', 'category' => 'Food & drink', 'website_url' => 'https://dhakaroasters.example',
            'description' => $this->story->brandDescriptions()['roasters'],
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
            'description' => $this->story->brandDescriptions()['padma'],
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
        $posts = $this->story->posts();

        $targets = ['both' => [$page, $profile], 'page' => [$page], 'profile' => [$profile]];
        foreach ($posts as $i => [$title, $text, $offset, $time, $audience, $state]) {
            $accounts = $targets[$audience];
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
        $threads = $this->story->threads();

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
        $timelines = $this->story->timelines();
        // [name, email, phone, lifecycle, source, score]; history comes in the visitor's language.
        $people = [
            ['Nusrat Jahan', 'nusrat.jahan@example.com', '+8801711000001', 'customer', 'whatsapp', 82],
            ['Tanvir Ahmed', 'tanvir.ahmed@example.com', '+8801711000002', 'lead', 'social_comment', 35],
            ['Farhana Islam', 'farhana.islam@example.com', '+8801711000003', 'prospect', 'social_comment', 58],
            ['Rafiq Hasan', 'rafiq.hasan@example.com', null, 'customer', 'social_comment', 64],
        ];

        $contacts = [];
        foreach ($people as [$name, $email, $phone, $lifecycle, $source, $score]) {
            $timeline = $timelines[$name] ?? [];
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
            'owner_id' => $owner->id, 'title' => $this->story->dealTitles()['banani'], 'stage_key' => 'proposal',
            'amount_minor' => 4500000, 'currency' => 'BDT', 'status' => 'open', 'expected_close_on' => $now->addDays(10)->toDateString(),
        ]);
        CrmDeal::query()->create([
            'workspace_id' => $workspace->id, 'brand_id' => $brand->id, 'pipeline_id' => $pipeline->id, 'contact_id' => $contact('Nusrat Jahan')->id,
            'owner_id' => $owner->id, 'title' => $this->story->dealTitles()['gulshan'], 'stage_key' => 'qualified',
            'amount_minor' => 1800000, 'currency' => 'BDT', 'status' => 'open', 'expected_close_on' => $now->addDays(21)->toDateString(),
        ]);
    }

    /** A followed (fictional) trade publication with stored items, so Social Hub has something to read. */
    private function news(Workspace $workspace, Brand $brand): void
    {
        $source = FeedSource::query()->create([
            'workspace_id' => $workspace->id, 'kind' => 'rss', 'brand_id' => $brand->id,
            'url' => 'https://dhaka-cafe-journal.example/feed.xml', 'url_hash' => hash('sha256', 'demo-dhaka-cafe-journal-'.$workspace->id),
            'title' => $this->story->newsSource(), 'last_fetched_at' => now(), 'last_success_at' => now(), 'next_fetch_at' => now()->addHour(),
        ]);
        // [title, text, hours ago, topics]
        $stories = $this->story->stories();
        $entries = [];
        foreach ($stories as $n => [$title, $text, $hoursAgo, $topics]) {
            $entries[] = new FeedEntry(
                externalId: 'demo-dcj-'.$n,
                url: 'https://dhaka-cafe-journal.example/stories/'.Str::slug($title),
                title: $title, text: $text, author: $this->story->newsSource(),
                publishedAt: now()->subHours($hoursAgo), topics: $topics,
            );
        }
        $this->feeds->store($source, $entries);
    }
}
