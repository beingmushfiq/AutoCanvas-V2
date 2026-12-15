<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Emergency stops: everything in a workspace, or one account.
        Schema::table('workspaces', function (Blueprint $t): void {
            $t->timestamp('automation_paused_at')->nullable();
            $t->foreignUuid('automation_paused_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('social_accounts', function (Blueprint $t): void {
            $t->timestamp('automation_paused_at')->nullable();
        });

        Schema::create('workflows', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('recipe', 60)->nullable();
            $t->string('status', 20)->default('draft'); // draft | active | paused
            $t->string('mode', 20)->default('assistant'); // assistant | copilot | autopilot
            $t->uuid('current_version_id')->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->json('activated_permissions')->nullable(); // the activator's permissions at activation
            $t->timestamp('activated_at')->nullable();
            $t->timestamp('next_run_at')->nullable()->index(); // schedule triggers
            $t->timestamps();
            $t->index(['workspace_id', 'status']);
        });

        // Immutable, validated definitions: trigger, conditions, actions, guardrails, scope.
        Schema::create('workflow_versions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workflow_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->json('definition');
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
            $t->unique(['workflow_id', 'version']);
        });

        Schema::create('workflow_runs', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('workflow_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('workflow_version_id')->constrained()->cascadeOnDelete();
            $t->string('trigger_type', 40);
            $t->string('event_key', 191); // de-duplicates the same event
            $t->json('event'); // sanitized, untrusted payload
            $t->boolean('dry_run')->default(false);
            $t->string('status', 20)->default('queued'); // queued | running | waiting | completed | blocked | failed | cancelled
            $t->string('summary', 300)->nullable();
            $t->timestamp('resume_at')->nullable()->index();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->unique(['workflow_id', 'event_key', 'dry_run'], 'workflow_runs_event_unique');
            $t->index(['workspace_id', 'created_at']);
        });

        Schema::create('workflow_steps', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('workflow_run_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position');
            $t->string('action', 40);
            $t->json('config');
            $t->string('status', 20)->default('pending'); // pending | running | waiting_approval | completed | skipped | blocked | failed
            $t->string('idempotency_key', 191)->unique();
            $t->json('decision')->nullable(); // {allowed, needs_approval, reasons[], checks[]}
            $t->json('output')->nullable();
            $t->string('error', 300)->nullable();
            $t->unsignedInteger('credits')->default(0);
            $t->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('lease_until')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['workflow_run_id', 'position']);
            $t->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['workflow_steps', 'workflow_runs', 'workflow_versions', 'workflows'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('social_accounts', fn (Blueprint $t) => $t->dropColumn('automation_paused_at'));
        Schema::table('workspaces', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('automation_paused_by');
            $t->dropColumn('automation_paused_at');
        });
    }
};
