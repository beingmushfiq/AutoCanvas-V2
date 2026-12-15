<?php

declare(strict_types=1);

use App\Modules\Tenancy\Application\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UGC (UGC_CREATION.md §6): invited creators, campaigns, rights as first-class records,
 * deliverables with revision lineage, review comments and externally paid milestones.
 */
return new class extends Migration
{
    public function up(): void
    {
        PermissionCatalog::sync(); // ugc.manage, ugc.submit and the creator role

        Schema::create('ugc_creators', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('email', 191);
            $t->string('handle', 80)->nullable();
            $t->string('country', 2)->nullable();
            $t->json('languages');
            $t->json('niches');
            $t->string('portfolio_url', 2048)->nullable();
            $t->string('rate_note', 255)->nullable();
            $t->text('notes')->nullable();
            $t->string('status', 20)->default('active'); // active | archived
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['workspace_id', 'email']);
        });

        Schema::create('ugc_campaigns', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('brand_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('status', 20)->default('draft'); // draft | open | closed
            $t->text('objective')->nullable();
            $t->text('audience')->nullable();
            $t->text('product')->nullable();
            $t->json('key_messages');
            $t->json('platforms');
            $t->json('deliverables'); // [{kind, quantity, duration_seconds, aspect_ratio, notes}]
            $t->text('creator_brief')->nullable(); // script, hooks and shot list shared with creators
            $t->unsignedBigInteger('budget')->nullable(); // minor units
            $t->string('currency', 3)->default('USD');
            $t->date('deadline')->nullable();
            $t->json('rights'); // expected licence: channels, territories, term_days, paid_usage, exclusivity_days, edits_allowed
            $t->timestamp('opened_at')->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['workspace_id', 'status']);
        });

        Schema::create('ugc_participants', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('campaign_id')->constrained('ugc_campaigns')->cascadeOnDelete();
            $t->foreignUuid('creator_id')->constrained('ugc_creators')->cascadeOnDelete();
            $t->string('status', 20)->default('invited'); // invited | accepted | declined | removed
            $t->unsignedBigInteger('fee')->nullable();
            $t->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('responded_at')->nullable();
            $t->timestamps();
            $t->unique(['campaign_id', 'creator_id']);
        });

        Schema::create('ugc_rights_grants', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('campaign_id')->constrained('ugc_campaigns')->cascadeOnDelete();
            $t->foreignUuid('creator_id')->constrained('ugc_creators')->cascadeOnDelete();
            $t->json('channels');
            $t->json('territories'); // ISO country codes or "worldwide"
            $t->date('starts_on');
            $t->date('ends_on');
            $t->boolean('paid_usage')->default(false);
            $t->boolean('whitelisting')->default(false);
            $t->date('exclusive_until')->nullable();
            $t->boolean('edits_allowed')->default(false);
            $t->boolean('sublicensing')->default(false);
            $t->string('status', 20)->default('proposed'); // proposed | active | revoked
            $t->foreignUuid('evidence_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $t->timestamp('accepted_at')->nullable();
            $t->foreignUuid('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->json('acceptance_evidence')->nullable(); // terms hash, time, hashed IP and user agent
            $t->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoked_reason', 255)->nullable();
            $t->timestamp('expiry_notified_at')->nullable();
            $t->timestamps();
            $t->index(['campaign_id', 'creator_id', 'status']);
        });

        Schema::create('ugc_releases', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('campaign_id')->constrained('ugc_campaigns')->cascadeOnDelete();
            $t->foreignUuid('creator_id')->constrained('ugc_creators')->cascadeOnDelete();
            $t->string('kind', 30);
            $t->string('subject', 160);
            $t->foreignUuid('evidence_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $t->string('note', 500)->nullable();
            $t->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('ugc_deliverables', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('campaign_id')->constrained('ugc_campaigns')->cascadeOnDelete();
            $t->foreignUuid('creator_id')->constrained('ugc_creators')->cascadeOnDelete();
            $t->string('title', 160);
            $t->string('status', 20)->default('submitted'); // submitted | changes_requested | approved | rejected
            $t->string('content_class', 20); // authentic | ai_assisted | synthetic | scripted
            $t->string('disclosure', 120)->nullable(); // e.g. "#ad", "Paid partnership", "AI-generated"
            $t->boolean('is_testimonial')->default(false);
            $t->text('substantiation')->nullable();
            $t->uuid('current_revision_id')->nullable();
            $t->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->foreignUuid('library_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $t->timestamps();
            $t->index(['campaign_id', 'status']);
        });

        // Every submission is kept: source file, who sent it and when.
        Schema::create('ugc_revisions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('deliverable_id')->constrained('ugc_deliverables')->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->foreignUuid('media_asset_id')->constrained('media_assets');
            $t->string('note', 1000)->nullable();
            $t->foreignUuid('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at');
            $t->unique(['deliverable_id', 'number']);
        });

        Schema::create('ugc_review_comments', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('deliverable_id')->constrained('ugc_deliverables')->cascadeOnDelete();
            $t->foreignUuid('revision_id')->nullable()->constrained('ugc_revisions')->nullOnDelete();
            $t->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('body');
            $t->unsignedInteger('at_seconds')->nullable();
            $t->timestamp('created_at');
        });

        // Paid outside AutoCanvas; marked paid only with a reference or proof (UGC_CREATION.md §5).
        Schema::create('ugc_payment_milestones', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('campaign_id')->constrained('ugc_campaigns')->cascadeOnDelete();
            $t->foreignUuid('creator_id')->constrained('ugc_creators')->cascadeOnDelete();
            $t->string('label', 120);
            $t->unsignedBigInteger('amount');
            $t->string('currency', 3);
            $t->date('due_on')->nullable();
            $t->string('status', 20)->default('planned'); // planned | paid_external | cancelled
            $t->date('paid_on')->nullable();
            $t->string('payment_reference', 120)->nullable();
            $t->foreignUuid('evidence_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $t->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // Creator uploads stay out of the brand's library until approved and added (origin "ugc").
        Schema::table('media_assets', function (Blueprint $t): void {
            $t->string('origin', 20)->default('library');
            $t->foreignUuid('ugc_deliverable_id')->nullable()->constrained('ugc_deliverables')->nullOnDelete();
            $t->string('content_class', 20)->nullable();
            $t->string('disclosure', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('media_assets', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('ugc_deliverable_id');
            $t->dropColumn(['origin', 'content_class', 'disclosure']);
        });
        foreach (['ugc_payment_milestones', 'ugc_review_comments', 'ugc_revisions', 'ugc_deliverables', 'ugc_releases', 'ugc_rights_grants', 'ugc_participants', 'ugc_campaigns', 'ugc_creators'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
