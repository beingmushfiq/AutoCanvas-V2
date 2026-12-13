<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Single-use OAuth state, bound to the user, workspace and provider (INTEGRATIONS.md §6).
        Schema::create('oauth_states', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('state_hash', 64)->unique();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_key', 40);
            $table->text('code_verifier'); // encrypted PKCE verifier
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('social_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('provider_key', 40);
            $table->string('provider_subject_id', 191);
            $table->string('display_name', 200);
            $table->foreignUuid('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('active'); // active | needs_reauthorization | revoked
            $table->json('scopes');
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('last_validated_at')->nullable();
            $table->string('last_error', 200)->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'provider_key', 'provider_subject_id'], 'social_connections_identity_unique');
            $table->index(['status', 'token_expires_at']);
        });

        // Envelope-encrypted secrets, kept apart from connection metadata and never serialized.
        Schema::create('oauth_credentials', function (Blueprint $table) {
            $table->foreignUuid('connection_id')->primary()->constrained('social_connections')->cascadeOnDelete();
            $table->text('encrypted_access_token');
            $table->text('encrypted_refresh_token')->nullable();
            $table->string('key_version', 40);
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('refreshed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('social_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('connection_id')->constrained('social_connections')->cascadeOnDelete();
            $table->foreignUuid('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_key', 40);
            $table->string('provider_account_id', 191);
            $table->string('account_type', 40);
            $table->string('display_name', 200);
            $table->string('username', 200)->nullable();
            $table->string('avatar_url', 2048)->nullable();
            $table->string('status', 20)->default('active'); // active | disconnected
            $table->timestamps();

            $table->unique(['connection_id', 'provider_account_id']);
            $table->index(['workspace_id', 'brand_id']);
        });

        // Authoritative for action availability; re-checked before every external action.
        Schema::create('account_capabilities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('social_account_id')->constrained()->cascadeOnDelete();
            $table->string('capability_key', 64);
            $table->string('status', 30);
            $table->string('reason', 300)->nullable();
            $table->json('required_scopes');
            $table->timestamp('checked_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['social_account_id', 'capability_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_capabilities');
        Schema::dropIfExists('social_accounts');
        Schema::dropIfExists('oauth_credentials');
        Schema::dropIfExists('social_connections');
        Schema::dropIfExists('oauth_states');
    }
};
