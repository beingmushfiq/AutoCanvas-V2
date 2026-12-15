<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Agency → client workspaces, with limits the agency allots explicitly (BILLING.md §8).
        Schema::table('workspaces', function (Blueprint $t): void {
            $t->foreignUuid('parent_workspace_id')->nullable()->constrained('workspaces')->nullOnDelete();
            $t->json('client_limits')->nullable();
        });

        // One subscription per paying workspace. Our states are independent of the gateway's (BILLING.md §6).
        Schema::create('subscriptions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('plan_key', 40);
            $t->string('interval', 10)->default('month'); // month | year
            $t->string('status', 20); // incomplete | trialing | active | past_due | grace_period | suspended | cancelled | expired
            $t->string('gateway', 20);
            $t->string('gateway_customer_id', 120)->nullable()->index();
            $t->string('gateway_subscription_id', 120)->nullable()->unique();
            $t->timestamp('current_period_start')->nullable();
            $t->timestamp('current_period_end')->nullable();
            $t->timestamp('trial_ends_at')->nullable();
            $t->timestamp('grace_ends_at')->nullable();
            $t->boolean('cancel_at_period_end')->default(false);
            $t->timestamp('ended_at')->nullable();
            $t->timestamp('last_event_at')->nullable(); // newest gateway event applied, for out-of-order delivery
            $t->timestamps();
        });

        // Checkout sessions we started: webhooks are matched against these, never trusted on their own.
        Schema::create('checkout_sessions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('gateway', 20);
            $t->string('gateway_session_id', 191)->nullable()->unique();
            $t->string('kind', 20); // subscription | credits
            $t->string('plan_key', 40)->nullable();
            $t->string('interval', 10)->nullable();
            $t->string('pack_key', 40)->nullable();
            $t->string('status', 20)->default('open'); // open | completed | expired
            $t->text('url')->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        // Every verified webhook, once (unique per gateway + event id), with what we did with it.
        Schema::create('billing_events', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('gateway', 20);
            $t->string('event_id', 191);
            $t->string('type', 80);
            $t->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $t->json('payload');
            $t->timestamp('occurred_at');
            $t->string('outcome', 20)->nullable(); // applied | ignored | stale | failed
            $t->string('error', 500)->nullable();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
            $t->unique(['gateway', 'event_id']);
        });

        Schema::create('invoices', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('gateway', 20);
            $t->string('gateway_invoice_id', 191)->unique();
            $t->string('number', 80)->nullable();
            $t->string('status', 20); // open | paid | void | uncollectible
            $t->unsignedBigInteger('amount_due');
            $t->unsignedBigInteger('amount_paid')->default(0);
            $t->string('currency', 3);
            $t->string('description', 255)->nullable();
            $t->text('hosted_url')->nullable();
            $t->timestamp('period_start')->nullable();
            $t->timestamp('period_end')->nullable();
            $t->timestamp('issued_at');
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->index(['workspace_id', 'issued_at']);
        });

        Schema::create('white_label_settings', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('brand_name', 80)->nullable();
            $t->foreignUuid('logo_asset_id')->nullable()->constrained('media_assets')->nullOnDelete();
            $t->string('accent_color', 7)->nullable();
            $t->string('support_email', 191)->nullable();
            $t->string('domain', 191)->nullable()->index();
            $t->string('domain_status', 20)->default('none'); // none | pending | verified | failed
            $t->string('domain_token', 64)->nullable();
            $t->string('domain_error', 255)->nullable();
            $t->timestamp('domain_checked_at')->nullable();
            $t->timestamp('domain_verified_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('white_label_settings');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('billing_events');
        Schema::dropIfExists('checkout_sessions');
        Schema::dropIfExists('subscriptions');
        Schema::table('workspaces', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('parent_workspace_id');
            $t->dropColumn('client_limits');
        });
    }
};
