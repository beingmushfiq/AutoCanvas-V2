<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bring-your-own provider keys: encrypted, never returned after creation.
        Schema::create('ai_provider_keys', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('provider_key', 40);
            $t->text('encrypted_key');
            $t->string('key_version', 20);
            $t->string('key_hint', 12); // last characters only, for recognition
            $t->string('status', 20)->default('untested'); // untested | valid | invalid
            $t->timestamp('last_tested_at')->nullable();
            $t->string('last_error', 300)->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['workspace_id', 'provider_key']);
        });

        Schema::create('ai_generation_jobs', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('brand_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('brand_profile_version_id')->nullable()->constrained('brand_profile_versions')->nullOnDelete();
            $t->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('task_type', 30);
            $t->string('provider_key', 40);
            $t->string('model', 120);
            $t->string('billing_route', 20); // managed | byok
            $t->string('prompt_template', 40);
            $t->json('input');
            $t->string('status', 30)->default('queued'); // queued | running | completed | failed
            $t->string('error_code', 60)->nullable();
            $t->string('error_message', 500)->nullable();
            $t->unsignedInteger('reserved_credits')->default(0);
            $t->unsignedInteger('charged_credits')->default(0);
            $t->json('usage')->nullable();
            $t->string('idempotency_key', 100);
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'idempotency_key']);
            $t->index(['workspace_id', 'created_at']);
        });

        Schema::create('ai_generation_outputs', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('ai_generation_job_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position');
            $t->text('text');
            $t->json('issues');
            $t->timestamp('created_at');
        });

        // Append-only credit ledger (BILLING.md §3): balance = sum(credits). Corrections are new entries.
        Schema::create('credit_ledger', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('entry_type', 20); // grant | expiry | reservation | release | charge | usage
            $t->integer('credits');
            $t->integer('balance_after');
            $t->string('period', 7); // YYYY-MM (UTC)
            $t->foreignUuid('ai_generation_job_id')->nullable()->constrained()->nullOnDelete();
            $t->string('provider_key', 40)->nullable();
            $t->string('model', 120)->nullable();
            $t->string('billing_route', 20)->nullable();
            $t->json('quantity')->nullable(); // tokens
            $t->bigInteger('amount_usd_micros')->nullable();
            $t->string('price_verified_at', 20)->nullable();
            $t->string('idempotency_key', 150);
            $t->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note', 200)->nullable();
            $t->timestamp('created_at');
            $t->unique('idempotency_key');
            $t->index(['workspace_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['credit_ledger', 'ai_generation_outputs', 'ai_generation_jobs', 'ai_provider_keys'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
