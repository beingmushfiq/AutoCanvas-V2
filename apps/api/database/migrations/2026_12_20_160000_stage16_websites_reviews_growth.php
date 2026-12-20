<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_collections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 80);
            $table->string('description', 300)->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'slug']);
            $table->index(['workspace_id', 'project_id']);
        });

        Schema::create('website_collection_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $table->foreignUuid('collection_id')->constrained('website_collections')->cascadeOnDelete();
            $table->string('slug', 120);
            $table->string('title', 200);
            $table->string('summary', 500)->nullable();
            $table->text('body');
            $table->string('author_name', 120)->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['collection_id', 'slug']);
            $table->index(['status', 'publish_at']);
            $table->index(['workspace_id', 'project_id']);
        });

        Schema::create('website_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 20)->default('page');
            $table->string('description', 300)->nullable();
            $table->json('sections');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'kind']);
        });

        Schema::create('website_analytics_daily', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $table->date('day');
            $table->string('path', 200);
            $table->string('referrer_host', 120)->default('');
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'day', 'path', 'referrer_host'], 'web_analytics_daily_unique');
            $table->index(['workspace_id', 'project_id', 'day']);
        });

        Schema::table('business_locations', function (Blueprint $table): void {
            $table->unsignedSmallInteger('reply_sla_hours')->default(24)->after('manager_id');
        });

        Schema::table('business_reviews', function (Blueprint $table): void {
            $table->foreignUuid('assigned_to')->nullable()->after('provider_reply')->constrained('users')->nullOnDelete();
            $table->timestamp('sla_due_at')->nullable()->after('assigned_to');
            $table->json('themes')->nullable()->after('sla_due_at');
            $table->index(['workspace_id', 'assigned_to']);
            $table->index(['location_id', 'sla_due_at']);
        });

        Schema::create('review_request_campaigns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('location_id')->constrained('business_locations')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('message', 600);
            $table->string('review_url', 500);
            $table->unsignedInteger('sent_count')->default(0);
            $table->string('status', 20)->default('draft');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_request_campaigns');

        Schema::table('business_reviews', function (Blueprint $table): void {
            $table->dropIndex(['workspace_id', 'assigned_to']);
            $table->dropIndex(['location_id', 'sla_due_at']);
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn(['sla_due_at', 'themes']);
        });

        Schema::table('business_locations', function (Blueprint $table): void {
            $table->dropColumn('reply_sla_hours');
        });

        Schema::dropIfExists('website_analytics_daily');
        Schema::dropIfExists('website_templates');
        Schema::dropIfExists('website_collection_entries');
        Schema::dropIfExists('website_collections');
    }
};
