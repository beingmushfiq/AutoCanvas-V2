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
        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->string('slug', 120)->unique();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        Schema::create('workspaces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('owner_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('type', 20); // personal | organization | client
            $table->string('name', 100);
            $table->string('slug', 120)->unique();
            $table->string('timezone', 64)->default('UTC');
            $table->string('locale', 16)->default('en');
            $table->char('currency', 3)->default('USD');
            $table->boolean('mfa_required')->default(false);
            $table->string('status', 20)->default('active');
            $table->timestamps();

            // One personal workspace per user.
            $table->unique(['owner_user_id', 'type']);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('description');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Null = system role available in every workspace; set = custom role of one workspace.
            $table->foreignUuid('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('name', 100);
            $table->string('description')->default('');
            $table->boolean('is_system')->default(false);
            $table->unsignedSmallInteger('rank')->default(0); // higher = more privileged, for display
            $table->timestamps();

            $table->unique(['workspace_id', 'key']);
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignUuid('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('workspace_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('active'); // active | suspended
            $table->timestamp('joined_at');
            $table->timestamps();

            $table->unique(['workspace_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('membership_roles', function (Blueprint $table) {
            $table->foreignUuid('membership_id')->constrained('workspace_memberships')->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained()->restrictOnDelete();
            $table->primary(['membership_id', 'role_id']);
        });

        Schema::create('invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('email', 254);
            $table->foreignUuid('role_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('token_hash', 64)->unique(); // SHA-256 of the emailed token; the token is never stored
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignUuid('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'email']);
        });

        Schema::create('audit_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('subject_type', 64)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('request_id', 128)->nullable();
            $table->char('ip_hash', 64)->nullable(); // HMAC, never the raw IP
            $table->json('metadata');
            $table->timestamp('occurred_at', 6);

            $table->index(['workspace_id', 'occurred_at']);
            $table->index(['actor_id', 'occurred_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->uuidMorphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        PermissionCatalog::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('invitations');
        Schema::dropIfExists('membership_roles');
        Schema::dropIfExists('workspace_memberships');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('workspaces');
        Schema::dropIfExists('organizations');
    }
};
