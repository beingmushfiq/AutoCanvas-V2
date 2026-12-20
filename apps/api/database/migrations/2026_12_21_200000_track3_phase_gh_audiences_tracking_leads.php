<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advertising_audiences', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('account_id')->nullable()->constrained('advertising_accounts')->nullOnDelete();
            $table->string('provider', 24);
            $table->string('name', 160);
            $table->string('audience_type', 32);
            $table->string('consent_basis', 300)->nullable();
            $table->string('status', 24)->default('ready');
            $table->json('lookalike_spec')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'provider', 'audience_type']);
        });

        Schema::create('advertising_tracking_integrations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('provider', 24);
            $table->string('integration_type', 40);
            $table->string('external_tag_id', 160);
            $table->string('domain', 200)->nullable();
            $table->string('attribution_window', 40)->nullable();
            $table->boolean('consent_required')->default(true);
            $table->string('status', 24)->default('configured');
            $table->timestamps();
            $table->index(['workspace_id', 'provider']);
        });

        Schema::create('advertising_conversion_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('tracking_id')->nullable()->constrained('advertising_tracking_integrations')->nullOnDelete();
            $table->string('provider', 24);
            $table->string('event_id', 160);
            $table->string('event_name', 80);
            $table->unsignedBigInteger('value_minor')->nullable();
            $table->string('currency', 3)->nullable();
            // Strictly SHA-256 hashed PII; raw email/phone are NEVER stored.
            $table->string('email_sha256', 64)->nullable();
            $table->string('phone_sha256', 64)->nullable();
            $table->boolean('consent_granted')->default(false);
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->unique(['workspace_id', 'provider', 'event_id'], 'ad_conv_events_ws_prov_eid_unique');
        });

        Schema::create('advertising_leads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('campaign_id')->nullable()->constrained('advertising_campaigns')->nullOnDelete();
            $table->foreignUuid('crm_contact_id')->nullable()->constrained('crm_contacts')->nullOnDelete();
            $table->string('provider', 24);
            $table->string('external_lead_id', 191);
            $table->string('full_name', 160);
            $table->string('email', 254)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('form_name', 160)->nullable();
            $table->string('status', 24)->default('new');
            $table->text('notes')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();
            $table->unique(['workspace_id', 'provider', 'external_lead_id'], 'ad_leads_ws_prov_ext_unique');
            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertising_leads');
        Schema::dropIfExists('advertising_conversion_events');
        Schema::dropIfExists('advertising_tracking_integrations');
        Schema::dropIfExists('advertising_audiences');
    }
};
