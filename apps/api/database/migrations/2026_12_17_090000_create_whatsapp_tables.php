<?php

declare(strict_types=1);

use App\Modules\Tenancy\Application\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp Business Platform (WHATSAPP_AUTOMATION.md §6): accounts and numbers, contacts with
 * append-only consent records and suppressions, conversations and messages with status history,
 * templates with versions, flows, campaigns and a webhook ledger for de-duplication.
 */
return new class extends Migration
{
    public function up(): void
    {
        PermissionCatalog::sync(); // whatsapp.manage

        Schema::create('whatsapp_business_accounts', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('provider', 20); // meta | simulated
            $t->string('waba_id', 64);
            $t->string('name', 160);
            $t->text('encrypted_token')->nullable();
            $t->string('token_key_version', 20)->nullable();
            $t->string('status', 20)->default('connected'); // connected | disconnected | error
            $t->string('last_error', 255)->nullable();
            $t->foreignUuid('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['provider', 'waba_id']);
        });

        Schema::create('whatsapp_phone_numbers', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('account_id')->constrained('whatsapp_business_accounts')->cascadeOnDelete();
            $t->foreignUuid('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->string('phone_number_id', 64)->unique();
            $t->string('display_number', 32);
            $t->string('verified_name', 160)->nullable();
            $t->string('quality_rating', 10)->default('GREEN'); // GREEN | YELLOW | RED | UNKNOWN
            $t->string('messaging_tier', 20)->default('TIER_250');
            $t->string('status', 20)->default('active'); // active | paused | disconnected
            $t->timestamps();
        });

        Schema::create('whatsapp_contacts', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('wa_id', 20); // E.164 digits without "+"
            $t->string('name', 160)->nullable();
            $t->json('tags');
            $t->string('language', 10)->nullable();
            $t->timestamps();
            $t->unique(['workspace_id', 'wa_id']);
        });

        // Append-only: the latest record per contact and purpose is the current state.
        Schema::create('whatsapp_consent_records', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('contact_id')->constrained('whatsapp_contacts')->cascadeOnDelete();
            $t->string('purpose', 20); // marketing | utility | authentication
            $t->string('status', 20); // granted | withdrawn
            $t->string('method', 30);
            $t->string('source', 255)->nullable();
            $t->string('notice_version', 40)->nullable();
            $t->string('language', 10)->nullable();
            $t->string('evidence', 500)->nullable();
            $t->foreignUuid('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('occurred_at');
            $t->timestamp('created_at');
            $t->index(['contact_id', 'purpose', 'occurred_at']);
        });

        Schema::create('whatsapp_suppressions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('wa_id', 20);
            $t->string('reason', 30); // opt_out | manual | invalid_number
            $t->string('note', 255)->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['workspace_id', 'wa_id']);
        });

        Schema::create('whatsapp_templates', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('account_id')->constrained('whatsapp_business_accounts')->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('language', 10);
            $t->string('category', 20);
            $t->text('body');
            $t->unsignedTinyInteger('variable_count')->default(0);
            $t->json('example');
            $t->string('status', 20)->default('draft'); // draft | pending | approved | rejected | paused | disabled
            $t->string('provider_template_id', 64)->nullable()->index();
            $t->string('rejection_reason', 255)->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('submitted_at')->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['account_id', 'name', 'language']);
        });

        Schema::create('whatsapp_template_versions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('template_id')->constrained('whatsapp_templates')->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->string('category', 20);
            $t->text('body');
            $t->string('status', 20);
            $t->string('rejection_reason', 255)->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
            $t->unique(['template_id', 'version']);
        });

        Schema::create('whatsapp_conversations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('phone_number_id')->constrained('whatsapp_phone_numbers')->cascadeOnDelete();
            $t->foreignUuid('contact_id')->constrained('whatsapp_contacts')->cascadeOnDelete();
            $t->string('status', 20)->default('open'); // open | pending | closed
            $t->string('control', 20)->default('human'); // human | automation
            $t->foreignUuid('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('review_reason', 255)->nullable(); // e.g. a possible opt-out a person should check
            $t->timestamp('last_inbound_at')->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->unsignedInteger('unread')->default(0);
            $t->timestamps();
            $t->unique(['phone_number_id', 'contact_id']);
            $t->index(['workspace_id', 'status', 'last_message_at']);
        });

        Schema::create('whatsapp_flows', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('phone_number_id')->constrained('whatsapp_phone_numbers')->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('status', 20)->default('draft'); // draft | active | paused
            $t->unsignedInteger('version')->default(1);
            $t->json('keywords');
            $t->json('steps'); // [{type: message|question|handoff, text, field?}]
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('whatsapp_flow_versions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('flow_id')->constrained('whatsapp_flows')->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->json('keywords');
            $t->json('steps');
            $t->timestamp('created_at');
            $t->unique(['flow_id', 'version']);
        });

        Schema::create('whatsapp_flow_runs', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('flow_id')->constrained('whatsapp_flows')->cascadeOnDelete();
            $t->unsignedInteger('flow_version');
            $t->foreignUuid('conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
            $t->unsignedInteger('step')->default(0);
            $t->string('status', 20)->default('running'); // running | completed | handed_off | stopped
            $t->json('answers');
            $t->timestamps();
            $t->index(['conversation_id', 'status']);
        });

        Schema::create('whatsapp_campaigns', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('phone_number_id')->constrained('whatsapp_phone_numbers')->cascadeOnDelete();
            $t->foreignUuid('template_id')->constrained('whatsapp_templates')->cascadeOnDelete();
            $t->string('name', 120);
            $t->json('audience_tags'); // empty = every contact with consent for the template's category
            $t->json('variables'); // values for {{1}}, {{2}}…
            $t->string('status', 20)->default('draft'); // draft | sending | sent
            $t->json('summary')->nullable(); // counts at launch
            $t->timestamp('launched_at')->nullable();
            $t->foreignUuid('launched_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('whatsapp_messages', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
            $t->string('direction', 3); // in | out
            $t->string('kind', 20); // text | template | other
            $t->text('body')->nullable();
            $t->foreignUuid('template_id')->nullable()->constrained('whatsapp_templates')->nullOnDelete();
            $t->string('category', 20)->nullable(); // service | marketing | utility | authentication (for cost)
            $t->string('origin', 20)->default('agent'); // agent | flow | campaign | customer
            $t->foreignUuid('campaign_id')->nullable()->constrained('whatsapp_campaigns')->nullOnDelete();
            $t->foreignUuid('flow_run_id')->nullable()->constrained('whatsapp_flow_runs')->nullOnDelete();
            $t->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 20); // queued | accepted | sent | delivered | read | failed | blocked | received
            $t->string('error', 255)->nullable();
            $t->string('provider_message_id', 128)->nullable()->unique();
            $t->string('idempotency_key', 120)->nullable()->unique();
            $t->timestamp('occurred_at');
            $t->timestamps();
            $t->index(['conversation_id', 'occurred_at']);
        });

        Schema::create('whatsapp_message_status_events', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('message_id')->constrained('whatsapp_messages')->cascadeOnDelete();
            $t->string('status', 20);
            $t->string('error', 255)->nullable();
            $t->timestamp('occurred_at');
            $t->timestamp('created_at');
        });

        // Every verified webhook change, once (dedupe and replay protection).
        Schema::create('whatsapp_webhook_events', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('provider', 20);
            $t->string('event_key', 191);
            $t->string('kind', 40);
            $t->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $t->string('outcome', 20)->nullable();
            $t->timestamp('received_at');
            $t->unique(['provider', 'event_key']);
        });
    }

    public function down(): void
    {
        foreach (['whatsapp_webhook_events', 'whatsapp_message_status_events', 'whatsapp_messages', 'whatsapp_campaigns', 'whatsapp_flow_runs', 'whatsapp_flow_versions', 'whatsapp_flows', 'whatsapp_conversations', 'whatsapp_template_versions', 'whatsapp_templates', 'whatsapp_suppressions', 'whatsapp_consent_records', 'whatsapp_contacts', 'whatsapp_phone_numbers', 'whatsapp_business_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
