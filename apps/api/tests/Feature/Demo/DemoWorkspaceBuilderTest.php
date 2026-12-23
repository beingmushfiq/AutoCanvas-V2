<?php

declare(strict_types=1);

use App\Modules\Brands\Domain\Brand;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Crm\Domain\CrmContact;
use App\Modules\Crm\Domain\CrmDeal;
use App\Modules\Demo\Application\DemoWorkspaceBuilder;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\Publishing\Domain\PublishingDestination;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\Tenancy\Domain\Workspace;

beforeEach(function (): void {
    [$this->owner, $this->ws] = orgOwner(name: 'Demo Studio');
    app(DemoWorkspaceBuilder::class)->build($this->ws, $this->owner);
});

it('fills the workspace with the fictional Dhaka Roasters brand on the pro plan', function (): void {
    $ws = Workspace::query()->findOrFail($this->ws->id);

    expect($ws->timezone)->toBe('Asia/Dhaka')
        ->and(Brand::query()->where('workspace_id', $ws->id)->pluck('name')->sort()->values()->all())->toBe(['Dhaka Roasters', 'Padma Textiles'])
        ->and(SocialAccount::query()->where('workspace_id', $ws->id)->where('provider_key', 'test_network')->pluck('display_name')->sort()->values()->all())
        ->toBe(['Dhaka Roasters', 'Dhaka Roasters Café']);
    $this->actingAs($this->owner)->getJson("/api/v1/workspaces/{$ws->id}/billing")->assertOk()->assertJsonPath('data.plan.key', 'pro');
    // Dhaka Roasters has an approved profile, so AI features have a voice to follow.
    expect(Brand::query()->where('workspace_id', $ws->id)->where('name', 'Dhaka Roasters')->firstOrFail()->approved_profile_version_id)->not->toBeNull();
});

it('creates a month of posts: published, scheduled and a draft', function (): void {
    $statuses = ContentItem::query()->where('workspace_id', $this->ws->id)->pluck('status')->countBy()->all();

    expect($statuses)->toBe(['published' => 4, 'scheduled' => 4, 'draft' => 1])
        ->and(PublishingDestination::query()->where('workspace_id', $this->ws->id)->where('status', 'published')->where('published_at', '<', now())->count())->toBe(6)
        ->and(PublishingDestination::query()->where('workspace_id', $this->ws->id)->where('status', 'scheduled')->where('scheduled_at', '>', now())->count())->toBe(6);

    // The launch post went out at 10:00 in Dhaka, which is 04:00 UTC.
    $launch = ContentItem::query()->where('workspace_id', $this->ws->id)->where('title', 'Winter blend launch')->firstOrFail();
    expect($launch->destinations()->firstOrFail()->published_at?->utc()->format('H:i'))->toBe('04:00');
});

it('opens inbox conversations, contacts and deals that the API serves', function (): void {
    expect(InboxConversation::query()->where('workspace_id', $this->ws->id)->where('status', 'open')->count())->toBe(3)
        ->and(CrmContact::query()->where('workspace_id', $this->ws->id)->count())->toBe(4)
        ->and(CrmDeal::query()->where('workspace_id', $this->ws->id)->count())->toBe(2);

    $this->actingAs($this->owner)->getJson("/api/v1/workspaces/{$this->ws->id}/content")->assertOk()->assertJsonCount(9, 'data');
});

it('follows a fictional news source so Social Hub has stories', function (): void {
    $titles = array_column($this->actingAs($this->owner)->getJson("/api/v1/workspaces/{$this->ws->id}/feed?mode=following")->assertOk()->json('data'), 'title');

    expect($titles)->toHaveCount(6)->and($titles[0])->toBe('Specialty coffee shops double in Gulshan and Banani');
});
