<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_platform_operator')->default(false)->after('status');
        });

        Schema::create('platform_controls', function (Blueprint $table): void {
            $table->string('key', 80)->primary();
            $table->string('category', 24);
            $table->boolean('value')->default(false);
            $table->string('description', 300);
            $table->string('reason', 500)->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('category');
        });

        Schema::create('platform_audit_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('target_type', 80)->nullable();
            $table->string('target_id', 80)->nullable();
            $table->string('reason', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->string('request_id', 80)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('occurred_at');
            $table->index(['occurred_at', 'action']);
            $table->index(['operator_id', 'occurred_at']);
        });

        Schema::create('support_access_grants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('operator_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 500);
            $table->string('scope', 40)->default('diagnostics');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_access_grants');
        Schema::dropIfExists('platform_audit_logs');
        Schema::dropIfExists('platform_controls');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_platform_operator');
        });
    }
};
