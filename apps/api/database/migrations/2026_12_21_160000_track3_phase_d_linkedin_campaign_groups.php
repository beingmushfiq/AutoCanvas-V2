<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // LinkedIn native hierarchy: Sponsored Account -> Campaign Group -> Campaign -> Creative
        Schema::create('advertising_campaign_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('account_id')->constrained('advertising_accounts')->cascadeOnDelete();
            $table->string('external_group_id', 191);
            $table->string('name', 200);
            $table->string('status', 32)->default('paused');
            $table->unsignedBigInteger('total_budget_minor')->nullable();
            $table->string('currency', 3)->default('USD');
            $table->json('native_metadata')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'external_group_id'], 'ad_camp_groups_acct_ext_unique');
            $table->index(['workspace_id', 'account_id']);
        });

        Schema::table('advertising_campaigns', function (Blueprint $table): void {
            $table->foreignUuid('campaign_group_id')->nullable()->after('account_id')
                ->constrained('advertising_campaign_groups')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('advertising_campaigns', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('campaign_group_id');
        });
        Schema::dropIfExists('advertising_campaign_groups');
    }
};
