<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            // Authors may approve their own content (on for personal workspaces).
            $table->boolean('allow_self_approval')->default(false)->after('mfa_required');
        });
        DB::table('workspaces')->where('type', 'personal')->update(['allow_self_approval' => true]);

        Schema::create('content_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('brand_id')->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->string('status', 30)->default('draft');
            $table->uuid('current_version_id')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['workspace_id', 'deleted_at', 'updated_at']);
            $table->index(['workspace_id', 'status']);
        });

        // Immutable snapshots: every save creates one; approvals and publishing bind to a version.
        Schema::create('content_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('content_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->json('body'); // {text, media_asset_ids, destinations:[{social_account_id, text_override}]}
            $table->char('checksum', 64);
            $table->uuid('brand_profile_version_id')->nullable();
            $table->string('change_summary', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->unique(['content_item_id', 'version_number']);
        });

        Schema::create('content_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('content_version_id')->constrained()->cascadeOnDelete();
            $table->string('status', 30); // pending | approved | changes_requested | invalidated
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('comment')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status', 'created_at']);
        });

        // One row per target account: its own schedule, status and outcome. Rows are committed in
        // the scheduling transaction and relayed to the queue afterwards (the table is the outbox).
        Schema::create('publishing_destinations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('content_version_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('social_account_id')->constrained()->restrictOnDelete();
            $table->string('status', 30);
            $table->timestamp('scheduled_at');
            $table->string('timezone', 64);
            // Sent to the provider on every attempt, so retries can never create a second post.
            $table->uuid('idempotency_key')->unique();
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->unsignedSmallInteger('check_count')->default(0);
            $table->timestamp('next_check_at')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->string('provider_post_id', 191)->nullable();
            $table->string('provider_url', 2048)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('last_error_code', 60)->nullable();
            $table->string('last_error', 300)->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
            $table->index(['workspace_id', 'scheduled_at']);
            $table->index(['status', 'next_check_at']);
        });

        Schema::create('publishing_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('destination_id')->constrained('publishing_destinations')->cascadeOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->string('outcome', 30)->nullable(); // published | processing | failed | retry | unknown
            $table->string('error_code', 60)->nullable();
            $table->string('error_summary', 300)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();

            $table->unique(['destination_id', 'attempt_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publishing_attempts');
        Schema::dropIfExists('publishing_destinations');
        Schema::dropIfExists('content_approvals');
        Schema::dropIfExists('content_versions');
        Schema::dropIfExists('content_items');
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('allow_self_approval'));
    }
};
