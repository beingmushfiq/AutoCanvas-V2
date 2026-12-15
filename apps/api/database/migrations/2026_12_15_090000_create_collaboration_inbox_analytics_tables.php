<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Collaboration: comment threads on content, with mentions.
        Schema::create('content_comments', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('content_item_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version_number');
            $t->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('body');
            $t->json('mentions'); // user ids
            $t->timestamp('resolved_at')->nullable();
            $t->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['content_item_id', 'created_at']);
        });

        // A review request can name a reviewer; any approver may still decide.
        Schema::table('content_approvals', function (Blueprint $t): void {
            $t->foreignUuid('assigned_to')->nullable()->after('requested_by')->constrained('users')->nullOnDelete();
        });

        Schema::create('notification_preferences', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 60);
            $t->boolean('in_app');
            $t->boolean('email');
            $t->timestamps();
            $t->unique(['user_id', 'type']);
        });

        // Inbox: each top-level comment on a connected account's post is a conversation.
        Schema::create('inbox_conversations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('social_account_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->string('external_id', 191);
            $t->string('post_external_id', 191)->nullable();
            $t->string('post_url', 2048)->nullable();
            $t->string('post_excerpt', 300)->nullable();
            $t->string('author_name', 200);
            $t->string('author_handle', 200)->nullable();
            $t->string('status', 20)->default('open'); // open | done
            $t->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('unread')->default(true);
            $t->timestamp('last_message_at');
            $t->timestamps();
            $t->unique(['social_account_id', 'external_id'], 'inbox_conversations_external_unique');
            $t->index(['workspace_id', 'status', 'last_message_at']);
        });

        Schema::create('inbox_messages', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('inbox_conversation_id')->constrained()->cascadeOnDelete();
            $t->string('direction', 10); // in | out
            $t->string('external_id', 191)->nullable();
            $t->string('author_name', 200);
            $t->text('body');
            $t->string('status', 20); // received | draft | sending | sent | failed | unknown
            $t->uuid('idempotency_key')->nullable()->unique();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('error', 300)->nullable();
            $t->timestamp('occurred_at');
            $t->timestamps();
            $t->index(['inbox_conversation_id', 'occurred_at']);
        });

        // Checkpoints for pulling inbox and analytics data per account.
        Schema::create('provider_sync_states', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('social_account_id')->constrained()->cascadeOnDelete();
            $t->string('stream', 20); // inbox | analytics
            $t->json('cursor')->nullable();
            $t->timestamp('last_attempt_at')->nullable();
            $t->timestamp('last_success_at')->nullable();
            $t->timestamp('next_sync_at')->nullable()->index();
            $t->unsignedSmallInteger('failures')->default(0);
            $t->string('last_error', 300)->nullable();
            $t->timestamps();
            $t->unique(['social_account_id', 'stream']);
        });

        // Analytics: one value per account (or published post), metric and period, as the source reported it.
        Schema::create('metric_observations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('social_account_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('publishing_destination_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('scope_key', 40); // 'account' or the destination id
            $t->string('metric_key', 60);
            $t->string('granularity', 10); // day | lifetime
            $t->string('period_key', 10); // YYYY-MM-DD or 'lifetime'
            $t->date('period_start')->nullable();
            $t->bigInteger('value');
            $t->boolean('is_simulated')->default(false);
            $t->string('definition_version', 10);
            $t->timestamp('captured_at');
            $t->timestamps();
            $t->unique(['social_account_id', 'scope_key', 'metric_key', 'granularity', 'period_key'], 'metric_observations_unique');
            $t->index(['workspace_id', 'metric_key', 'period_start']);
        });
    }

    public function down(): void
    {
        foreach (['metric_observations', 'provider_sync_states', 'inbox_messages', 'inbox_conversations', 'notification_preferences', 'content_comments'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('content_approvals', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('assigned_to');
        });
    }
};
