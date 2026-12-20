<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->unsignedInteger('low_credit_threshold')->nullable()->after('allow_self_approval');
            $table->string('low_credit_alerted_period', 7)->nullable()->after('low_credit_threshold');
        });

        Schema::create('ai_image_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('brand_profile_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('media_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $table->string('provider_key', 40);
            $table->string('model', 120);
            $table->string('billing_route', 20);
            $table->text('prompt');
            $table->string('size', 20);
            $table->string('status', 20)->default('queued');
            $table->boolean('is_simulated')->default(false);
            $table->string('disclosure', 200)->default('AI-generated image');
            $table->string('error_code', 80)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->integer('reserved_credits')->default(0);
            $table->integer('charged_credits')->default(0);
            $table->json('usage')->nullable();
            $table->string('idempotency_key', 100);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'idempotency_key'], 'ai_img_jobs_ws_idem_unique');
            $table->index(['workspace_id', 'created_at'], 'ai_img_jobs_ws_created_idx');
            $table->index(['status', 'started_at'], 'ai_img_jobs_status_started_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_image_jobs');

        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn(['low_credit_threshold', 'low_credit_alerted_period']);
        });
    }
};
