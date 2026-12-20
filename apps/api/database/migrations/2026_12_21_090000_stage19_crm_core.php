<?php

declare(strict_types=1);

use App\Modules\Tenancy\Application\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_companies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('name', 160);
            $table->string('domain', 160)->nullable();
            $table->string('industry', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'name']);
        });

        Schema::create('crm_contacts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->foreignUuid('company_id')->nullable()->constrained('crm_companies')->nullOnDelete();
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('full_name', 160);
            $table->string('email_normalized', 254)->nullable();
            $table->string('phone_e164', 40)->nullable();
            $table->string('lifecycle', 24)->default('lead');
            $table->string('source', 60)->nullable();
            $table->string('source_ref', 160)->nullable();
            $table->json('attribution')->nullable();
            $table->unsignedTinyInteger('score')->default(0);
            $table->json('score_factors')->nullable();
            $table->boolean('consent_marketing')->default(false);
            $table->uuid('merged_into_id')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'email_normalized'], 'crm_contacts_ws_email_unique');
            $table->unique(['workspace_id', 'phone_e164'], 'crm_contacts_ws_phone_unique');
            $table->index(['workspace_id', 'lifecycle']);
        });

        Schema::create('crm_contact_identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('contact_id')->constrained('crm_contacts')->cascadeOnDelete();
            $table->string('channel', 32);
            $table->string('external_id', 191);
            $table->string('label', 160)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'channel', 'external_id'], 'crm_identities_unique');
            $table->index(['workspace_id', 'contact_id']);
        });

        Schema::create('crm_pipelines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('is_default')->default(false);
            $table->json('stages');
            $table->timestamps();
            $table->index(['workspace_id', 'is_default']);
        });

        Schema::create('crm_deals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->foreignUuid('pipeline_id')->constrained('crm_pipelines')->cascadeOnDelete();
            $table->foreignUuid('contact_id')->nullable()->constrained('crm_contacts')->nullOnDelete();
            $table->foreignUuid('company_id')->nullable()->constrained('crm_companies')->nullOnDelete();
            $table->foreignUuid('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('stage_key', 64);
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->string('currency', 3)->default('USD');
            $table->string('status', 16)->default('open');
            $table->date('expected_close_on')->nullable();
            $table->json('attribution')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'pipeline_id', 'stage_key']);
        });

        Schema::create('crm_timeline_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('contact_id')->constrained('crm_contacts')->cascadeOnDelete();
            $table->foreignUuid('deal_id')->nullable()->constrained('crm_deals')->nullOnDelete();
            $table->string('type', 40);
            $table->string('source', 60);
            $table->string('summary', 1000);
            $table->json('metadata')->nullable();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->index(['workspace_id', 'contact_id', 'occurred_at'], 'crm_timeline_ws_contact_idx');
        });

        PermissionCatalog::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_timeline_events');
        Schema::dropIfExists('crm_deals');
        Schema::dropIfExists('crm_pipelines');
        Schema::dropIfExists('crm_contact_identities');
        Schema::dropIfExists('crm_contacts');
        Schema::dropIfExists('crm_companies');
    }
};
