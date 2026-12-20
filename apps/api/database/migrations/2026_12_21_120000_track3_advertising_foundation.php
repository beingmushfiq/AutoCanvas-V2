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
        Schema::create('advertising_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('provider', 24);
            $table->string('external_user_id', 191)->nullable();
            $table->string('label', 160)->nullable();
            $table->text('access_token_encrypted')->nullable();
            $table->text('refresh_token_encrypted')->nullable();
            $table->json('scopes')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('status', 32)->default('active');
            $table->text('last_error')->nullable();
            $table->foreignUuid('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'provider', 'status']);
        });

        Schema::create('advertising_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('connection_id')->nullable()->constrained('advertising_connections')->nullOnDelete();
            $table->foreignUuid('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('provider', 24);
            $table->string('external_account_id', 191);
            $table->string('name', 191);
            $table->string('currency', 3)->default('USD');
            $table->string('timezone', 64)->default('UTC');
            $table->string('status', 32)->default('active');
            $table->string('health', 32)->default('healthy');
            $table->string('billing_status', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'provider', 'external_account_id'], 'ad_accounts_ws_provider_ext_unique');
            $table->index(['workspace_id', 'provider', 'status']);
        });

        Schema::create('advertising_account_capabilities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('account_id')->constrained('advertising_accounts')->cascadeOnDelete();
            $table->string('provider', 24);
            $table->string('api_product', 64);
            $table->string('resource_type', 64);
            $table->string('operation', 64);
            $table->string('state', 32);
            $table->string('required_permission', 120)->nullable();
            $table->string('api_version', 32);
            $table->text('restriction_reason')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'api_product', 'resource_type', 'operation'], 'ad_caps_acct_op_unique');
            $table->index(['workspace_id', 'provider']);
        });

        Schema::create('advertising_budget_policies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->string('scope', 24);
            $table->string('scope_id', 80);
            $table->string('currency', 3)->default('USD');
            $table->unsignedBigInteger('max_daily_spend_minor')->nullable();
            $table->unsignedBigInteger('max_lifetime_spend_minor')->nullable();
            $table->unsignedBigInteger('max_monthly_spend_minor')->nullable();
            $table->unsignedSmallInteger('max_budget_increase_pct')->default(0);
            $table->unsignedTinyInteger('warning_threshold_pct')->default(80);
            $table->boolean('auto_pause_enabled')->default(false);
            $table->unsignedTinyInteger('autonomy_level')->default(1);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'scope', 'scope_id'], 'ad_budget_policies_ws_scope_unique');
        });

        Schema::create('advertising_audit_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80);
            $table->string('target_type', 64)->nullable();
            $table->string('target_id', 120)->nullable();
            $table->json('metadata')->nullable();
            $table->string('request_id', 80)->nullable();
            $table->timestamp('occurred_at');
            $table->index(['workspace_id', 'occurred_at']);
            $table->index(['workspace_id', 'action']);
        });

        Schema::create('fx_rates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('base_currency', 3);
            $table->string('quote_currency', 3);
            $table->decimal('rate_decimal', 18, 8);
            $table->string('source', 80);
            $table->timestamp('as_of_at');
            $table->timestamps();
            $table->unique(['base_currency', 'quote_currency', 'source', 'as_of_at'], 'fx_rates_pair_source_time_unique');
            $table->index(['base_currency', 'quote_currency', 'as_of_at']);
        });

        PermissionCatalog::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('fx_rates');
        Schema::dropIfExists('advertising_audit_logs');
        Schema::dropIfExists('advertising_budget_policies');
        Schema::dropIfExists('advertising_account_capabilities');
        Schema::dropIfExists('advertising_accounts');
        Schema::dropIfExists('advertising_connections');
    }
};
