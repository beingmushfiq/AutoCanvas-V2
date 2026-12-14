<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where feed items come from: a connected account or a followed RSS/Atom feed.
        Schema::create('feed_sources', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 30); // connected_account | rss
            $t->foreignUuid('social_account_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('url', 2048)->nullable();
            $t->char('url_hash', 64)->nullable();
            $t->string('title', 300);
            $t->string('site_url', 2048)->nullable();
            $t->string('status', 20)->default('active'); // active | paused | failing
            $t->timestamp('last_fetched_at')->nullable();
            $t->timestamp('last_success_at')->nullable();
            $t->timestamp('next_fetch_at')->nullable()->index();
            $t->unsignedSmallInteger('consecutive_failures')->default(0);
            $t->string('last_error', 500)->nullable();
            $t->json('checkpoint')->nullable(); // etag, last_modified, provider cursor
            $t->unsignedInteger('items_collected')->default(0);
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['workspace_id', 'url_hash'], 'feed_sources_url_unique');
            $t->unique(['workspace_id', 'social_account_id'], 'feed_sources_account_unique');
        });

        Schema::create('feed_items', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('feed_source_id')->constrained()->cascadeOnDelete();
            $t->char('dedupe_key', 64);
            $t->string('external_id', 500);
            $t->string('canonical_url', 2048)->nullable();
            $t->string('author_name', 300)->nullable();
            $t->string('title', 500)->nullable();
            $t->text('text_excerpt')->nullable();
            $t->string('content_format', 20)->default('post'); // post | article | image | video
            $t->string('language', 12)->nullable();
            $t->json('topics');
            $t->json('metrics'); // [{key, value, captured_at, definition}]
            $t->json('fields_collected');
            $t->timestamp('published_at')->nullable();
            $t->timestamp('collected_at');
            $t->timestamp('sort_at');
            $t->timestamps();
            $t->unique(['workspace_id', 'dedupe_key'], 'feed_items_dedupe_unique');
            $t->index(['workspace_id', 'sort_at']);
        });

        // Team-level saved items.
        Schema::create('feed_saves', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('feed_item_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('saved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
            $t->unique(['workspace_id', 'feed_item_id']);
        });

        // Personal feedback that shapes ranking; can be reset.
        Schema::create('feed_feedback', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('feed_item_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('feed_source_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20); // hide | not_relevant | more_like_this
            $t->timestamp('created_at');
            $t->unique(['user_id', 'feed_item_id', 'type']);
            $t->index(['workspace_id', 'user_id']);
        });

        Schema::create('feed_preferences', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->json('topics');
            $t->timestamps();
            $t->unique(['workspace_id', 'user_id']);
        });

        Schema::create('feed_saved_views', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 100);
            $t->json('filters');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['feed_saved_views', 'feed_preferences', 'feed_feedback', 'feed_saves', 'feed_items', 'feed_sources'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
