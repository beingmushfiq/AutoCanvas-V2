<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_brand_scopes', function (Blueprint $table): void {
            $table->foreignUuid('workspace_membership_id')->constrained('workspace_memberships')->cascadeOnDelete();
            $table->foreignUuid('brand_id')->constrained('brands')->cascadeOnDelete();
            $table->primary(['workspace_membership_id', 'brand_id'], 'membership_brand_scopes_pk');
        });

        Schema::create('workspace_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('open');
            $table->string('priority', 20)->default('normal');
            $table->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('entity_type', 40)->nullable();
            $table->uuid('entity_id')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'status'], 'ws_tasks_ws_status_idx');
            $table->index(['workspace_id', 'entity_type', 'entity_id'], 'ws_tasks_ws_entity_idx');
        });

        Schema::create('inbox_saved_replies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->string('shortcut', 40)->nullable();
            $table->text('body');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['workspace_id', 'title'], 'inbox_saved_replies_ws_title_idx');
        });

        Schema::table('workflows', function (Blueprint $table): void {
            $table->text('webhook_secret_encrypted')->nullable()->after('next_run_at');
        });
    }

    public function down(): void
    {
        Schema::table('workflows', function (Blueprint $table): void {
            $table->dropColumn('webhook_secret_encrypted');
        });

        Schema::dropIfExists('inbox_saved_replies');
        Schema::dropIfExists('workspace_tasks');
        Schema::dropIfExists('membership_brand_scopes');
    }
};
