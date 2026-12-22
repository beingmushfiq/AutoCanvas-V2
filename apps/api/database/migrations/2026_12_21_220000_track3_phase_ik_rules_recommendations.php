<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advertising_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('scope', 24)->default('workspace');
            $table->string('trigger', 40);
            $table->string('action', 40);
            $table->json('conditions')->nullable();
            $table->boolean('dry_run')->default(true);
            $table->boolean('enabled')->default(true);
            $table->boolean('requires_approval')->default(true);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'enabled']);
        });

        Schema::create('advertising_optimization_recommendations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('campaign_id')->nullable()->constrained('advertising_campaigns')->nullOnDelete();
            $table->string('provider', 24);
            $table->string('action_type', 40);
            $table->string('title', 200);
            $table->text('evidence');
            $table->string('confidence', 16)->default('medium');
            $table->string('risk', 16)->default('low');
            $table->string('status', 24)->default('pending');
            $table->timestamps();
            $table->index(['workspace_id', 'status'], 'ad_opt_recs_ws_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertising_optimization_recommendations');
        Schema::dropIfExists('advertising_rules');
    }
};
