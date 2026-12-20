<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advertising_campaigns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('account_id')->constrained('advertising_accounts')->cascadeOnDelete();
            $table->foreignUuid('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('provider', 24);
            $table->string('external_campaign_id', 191)->nullable();
            $table->string('idempotency_key', 128)->nullable();
            $table->string('name', 200);
            $table->string('campaign_type', 64);
            $table->string('objective', 64);
            $table->string('status', 32)->default('draft');
            $table->string('provider_status', 64)->nullable();
            $table->string('currency', 3)->default('USD');
            $table->unsignedBigInteger('daily_budget_minor')->nullable();
            $table->unsignedBigInteger('lifetime_budget_minor')->nullable();
            $table->json('special_ad_categories')->nullable();
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->text('last_error')->nullable();
            $table->json('native_metadata')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'idempotency_key'], 'ad_campaigns_ws_idem_unique');
            $table->unique(['account_id', 'external_campaign_id'], 'ad_campaigns_acct_ext_unique');
            $table->index(['workspace_id', 'provider', 'status']);
        });

        // Meta native child resource: Campaign -> Ad Set -> Ad -> Creative
        Schema::create('advertising_ad_sets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('campaign_id')->constrained('advertising_campaigns')->cascadeOnDelete();
            $table->string('external_ad_set_id', 191)->nullable();
            $table->string('name', 200);
            $table->string('status', 32)->default('paused');
            $table->unsignedBigInteger('daily_budget_minor')->nullable();
            $table->json('native_metadata')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'external_ad_set_id'], 'ad_sets_camp_ext_unique');
            $table->index(['workspace_id', 'campaign_id']);
        });

        // Google (Search / Display / Demand Gen / Shopping) & TikTok native child resource
        Schema::create('advertising_ad_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('campaign_id')->constrained('advertising_campaigns')->cascadeOnDelete();
            $table->string('external_ad_group_id', 191)->nullable();
            $table->string('name', 200);
            $table->string('status', 32)->default('paused');
            $table->unsignedBigInteger('daily_budget_minor')->nullable();
            $table->json('native_metadata')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'external_ad_group_id'], 'ad_groups_camp_ext_unique');
            $table->index(['workspace_id', 'campaign_id']);
        });

        // Google Performance Max native child resource (never forced into ad groups)
        Schema::create('advertising_asset_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('campaign_id')->constrained('advertising_campaigns')->cascadeOnDelete();
            $table->string('external_asset_group_id', 191)->nullable();
            $table->string('name', 200);
            $table->string('status', 32)->default('paused');
            $table->json('native_metadata')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'external_asset_group_id'], 'asset_groups_camp_ext_unique');
            $table->index(['workspace_id', 'campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertising_asset_groups');
        Schema::dropIfExists('advertising_ad_groups');
        Schema::dropIfExists('advertising_ad_sets');
        Schema::dropIfExists('advertising_campaigns');
    }
};
