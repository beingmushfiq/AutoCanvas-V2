<?php

declare(strict_types=1);

use App\Modules\Tenancy\Application\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Local presence and reviews (LOCAL_PRESENCE_AND_REPUTATION.md §6). Provider-sourced content
 * (profiles, reviews, provider replies) carries retrieval and retention-expiry timestamps and is
 * purged after 30 days; AutoCanvas's own drafts, change requests and events are kept separately.
 */
return new class extends Migration
{
    public function up(): void
    {
        PermissionCatalog::sync(); // location.manage, review.reply

        Schema::create('business_profile_connections', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('provider', 20); // fixture | google
            $t->string('account_id', 120);
            $t->string('account_name', 160);
            $t->string('status', 20)->default('connected');
            $t->json('fixture_state')->nullable(); // the fixture provider's "remote" data
            $t->string('attestation', 500);
            $t->foreignUuid('attested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('attested_at');
            $t->timestamp('last_synced_at')->nullable();
            $t->timestamps();
            $t->index('workspace_id');
        });

        Schema::create('business_locations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('connection_id')->constrained('business_profile_connections')->cascadeOnDelete();
            $t->string('provider_location_id', 160);
            $t->string('title', 200);
            $t->boolean('verified')->default(false);
            $t->boolean('managed')->default(false);
            $t->foreignUuid('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->string('group_name', 80)->nullable();
            $t->foreignUuid('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('profile')->nullable(); // provider content, retention-limited
            $t->timestamp('retrieved_at')->nullable();
            $t->timestamp('retention_expires_at')->nullable();
            $t->timestamps();
            $t->unique(['connection_id', 'provider_location_id']);
        });

        Schema::create('business_profile_change_requests', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('location_id')->constrained('business_locations')->cascadeOnDelete();
            $t->json('changes');
            $t->string('note', 500)->nullable();
            $t->string('status', 20)->default('draft'); // draft | submitted | applied | failed
            $t->string('error', 255)->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('consent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('consent_at')->nullable();
            $t->timestamp('applied_at')->nullable();
            $t->timestamps();
        });

        Schema::create('business_reviews', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('location_id')->constrained('business_locations')->cascadeOnDelete();
            $t->string('provider_review_id', 160);
            $t->string('reviewer_name', 160)->nullable();
            $t->unsignedTinyInteger('rating');
            $t->text('comment')->nullable();
            $t->timestamp('reviewed_at');
            $t->json('provider_reply')->nullable(); // {comment, state, policy_reason, updated_at}
            $t->timestamp('retrieved_at');
            $t->timestamp('retention_expires_at');
            $t->timestamps();
            $t->unique(['location_id', 'provider_review_id']);
            $t->index(['workspace_id', 'reviewed_at']);
        });

        Schema::create('business_review_replies', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('location_id')->constrained('business_locations')->cascadeOnDelete();
            $t->foreignUuid('review_id')->nullable()->constrained('business_reviews')->nullOnDelete();
            $t->string('provider_review_id', 160);
            $t->text('text');
            $t->string('status', 20)->default('draft'); // draft | approved | submitted | superseded
            $t->json('checks');
            $t->uuid('ai_generation_id')->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->foreignUuid('consent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('consent_at')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->string('moderation_state', 20)->nullable(); // PENDING | APPROVED | REJECTED
            $t->string('policy_reason', 255)->nullable();
            $t->timestamps();
            $t->index(['location_id', 'provider_review_id']);
        });

        Schema::create('business_review_events', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('location_id')->constrained('business_locations')->cascadeOnDelete();
            $t->string('provider_review_id', 160)->nullable();
            $t->string('type', 40);
            $t->string('message', 255);
            $t->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['location_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['business_review_events', 'business_review_replies', 'business_reviews', 'business_profile_change_requests', 'business_locations', 'business_profile_connections'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
