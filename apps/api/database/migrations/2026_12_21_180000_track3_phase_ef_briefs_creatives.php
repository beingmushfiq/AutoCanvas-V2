<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advertising_campaign_briefs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('name', 200);
            $table->string('objective', 64);
            $table->text('description')->nullable();
            $table->string('target_audience', 500)->nullable();
            $table->string('geo_market', 200)->nullable();
            $table->string('offer', 300)->nullable();
            $table->string('landing_page_url', 500)->nullable();
            $table->string('primary_cta', 60)->nullable();
            $table->string('conversion_goal', 100)->nullable();
            $table->string('overall_status', 24)->default('draft');
            $table->json('compatibility_warnings')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'overall_status']);
        });

        Schema::table('advertising_campaigns', function (Blueprint $table): void {
            $table->foreignUuid('brief_id')->nullable()->after('workspace_id')
                ->constrained('advertising_campaign_briefs')->nullOnDelete();
        });

        Schema::create('advertising_creatives', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('campaign_id')->nullable()->constrained('advertising_campaigns')->nullOnDelete();
            $table->foreignUuid('source_content_id')->nullable()->constrained('content_items')->nullOnDelete();
            $table->uuid('media_asset_id')->nullable();
            $table->string('provider', 24);
            $table->string('origin', 32);
            $table->string('format', 32);
            $table->string('headline', 200);
            $table->text('primary_text')->nullable();
            $table->string('description', 500)->nullable();
            $table->string('cta', 60)->nullable();
            $table->string('destination_url', 500)->nullable();
            $table->string('aspect_ratio', 20)->nullable();
            $table->string('validation_status', 24)->default('pending');
            $table->json('validation_errors')->nullable();
            $table->json('validation_warnings')->nullable();
            $table->json('native_metadata')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'provider', 'origin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertising_creatives');
        Schema::table('advertising_campaigns', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('brief_id');
        });
        Schema::dropIfExists('advertising_campaign_briefs');
    }
};
