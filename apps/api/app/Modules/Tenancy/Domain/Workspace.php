<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Domain;

use App\Modules\Ai\Domain\AiGenerationJob;
use App\Modules\Ai\Domain\AiImageJob;
use App\Modules\Automation\Domain\Workflow;
use App\Modules\Automation\Domain\WorkflowRun;
use App\Modules\Automation\Domain\WorkflowStep;
use App\Modules\Brands\Domain\Brand;
use App\Modules\Collaboration\Domain\WorkspaceTask;
use App\Modules\Content\Domain\ContentItem;
use App\Modules\Feed\Domain\FeedItem;
use App\Modules\Feed\Domain\FeedSavedView;
use App\Modules\Feed\Domain\FeedSource;
use App\Modules\Inbox\Domain\InboxConversation;
use App\Modules\Inbox\Domain\InboxSavedReply;
use App\Modules\Media\Domain\MediaAsset;
use App\Modules\SocialConnections\Domain\SocialAccount;
use App\Modules\SocialConnections\Domain\SocialConnection;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The tenant boundary. Every tenant-owned record carries workspace_id.
 *
 * @property string $id
 * @property string|null $organization_id
 * @property string|null $owner_user_id
 * @property WorkspaceType $type
 * @property string $name
 * @property string $slug
 * @property string $timezone
 * @property string $locale
 * @property string $currency
 * @property bool $mfa_required
 * @property bool $allow_self_approval
 * @property int|null $low_credit_threshold
 * @property string|null $low_credit_alerted_period
 * @property Carbon|null $automation_paused_at
 * @property string|null $automation_paused_by
 * @property string|null $parent_workspace_id
 * @property array<string, int>|null $client_limits
 * @property Carbon|null $demo_expires_at
 * @property-read Workspace|null $parent
 * @property-read Organization|null $organization
 */
#[Fillable(['organization_id', 'owner_user_id', 'type', 'name', 'slug', 'timezone', 'locale', 'currency', 'mfa_required', 'allow_self_approval'])]
#[UseFactory(WorkspaceFactory::class)]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, HasUuids;

    /** Mirrors the column defaults so they are present before a refresh. */
    protected $attributes = ['timezone' => 'UTC', 'locale' => 'en', 'currency' => 'USD', 'mfa_required' => false, 'allow_self_approval' => false, 'status' => 'active'];

    protected function casts(): array
    {
        return [
            'type' => WorkspaceType::class,
            'mfa_required' => 'boolean',
            'allow_self_approval' => 'boolean',
            'low_credit_threshold' => 'integer',
            'automation_paused_at' => 'datetime',
            'client_limits' => 'array',
            'demo_expires_at' => 'datetime',
        ];
    }

    /** A live demo sandbox (D-235): fictional, simulated providers only, deleted when it expires. */
    public function isDemo(): bool
    {
        return $this->demo_expires_at !== null;
    }

    public function isOrganization(): bool
    {
        return $this->type === WorkspaceType::Organization;
    }

    /**
     * The agency workspace that manages and pays for this client workspace.
     *
     * @return BelongsTo<Workspace, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'parent_workspace_id');
    }

    /** @return HasMany<Workspace, $this> */
    public function clients(): HasMany
    {
        return $this->hasMany(Workspace::class, 'parent_workspace_id');
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<WorkspaceMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMembership::class);
    }

    /** @return HasMany<Brand, $this> */
    public function brands(): HasMany
    {
        return $this->hasMany(Brand::class);
    }

    /** @return HasMany<MediaAsset, $this> */
    public function media(): HasMany
    {
        // The content library. Creator submissions and rights evidence (other origins) are reached through UGC.
        return $this->hasMany(MediaAsset::class)->where('origin', 'library');
    }

    /** @return HasMany<SocialConnection, $this> */
    public function connections(): HasMany
    {
        return $this->hasMany(SocialConnection::class);
    }

    /** @return HasMany<SocialAccount, $this> */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** @return HasMany<ContentItem, $this> */
    public function contents(): HasMany
    {
        return $this->hasMany(ContentItem::class);
    }

    /** @return HasMany<FeedSource, $this> */
    public function feedSources(): HasMany
    {
        return $this->hasMany(FeedSource::class);
    }

    /** @return HasMany<FeedItem, $this> */
    public function feedItems(): HasMany
    {
        return $this->hasMany(FeedItem::class);
    }

    /** @return HasMany<FeedSavedView, $this> */
    public function feedViews(): HasMany
    {
        return $this->hasMany(FeedSavedView::class);
    }

    /** @return HasMany<AiGenerationJob, $this> */
    public function aiGenerations(): HasMany
    {
        return $this->hasMany(AiGenerationJob::class);
    }

    /** @return HasMany<AiImageJob, $this> */
    public function aiImages(): HasMany
    {
        return $this->hasMany(AiImageJob::class);
    }

    /** @return HasMany<InboxConversation, $this> */
    public function inboxConversations(): HasMany
    {
        return $this->hasMany(InboxConversation::class);
    }

    /** @return HasMany<InboxSavedReply, $this> */
    public function savedReplies(): HasMany
    {
        return $this->hasMany(InboxSavedReply::class);
    }

    /** @return HasMany<WorkspaceTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(WorkspaceTask::class);
    }

    /** @return HasMany<Workflow, $this> */
    public function workflows(): HasMany
    {
        return $this->hasMany(Workflow::class);
    }

    /** @return HasMany<WorkflowRun, $this> */
    public function workflowRuns(): HasMany
    {
        return $this->hasMany(WorkflowRun::class);
    }

    /** @return HasMany<WorkflowStep, $this> */
    public function workflowSteps(): HasMany
    {
        return $this->hasMany(WorkflowStep::class);
    }

    /** @return HasMany<Invitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }
}
