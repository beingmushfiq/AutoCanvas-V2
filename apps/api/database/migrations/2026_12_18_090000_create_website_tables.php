<?php

declare(strict_types=1);

use App\Modules\Tenancy\Application\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website Studio (WEBSITE_STUDIO.md §5): projects with a brief and theme, pages with immutable
 * revisions and approval, redirects, forms and their (encrypted) submissions, domains with
 * ownership proof, immutable releases with an event history, and delivery milestones.
 */
return new class extends Migration
{
    public function up(): void
    {
        PermissionCatalog::sync(); // website.edit, website.publish

        Schema::create('website_projects', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('slug', 80)->unique(); // the simulated host's path; never reused
            $t->string('site_type', 20);
            $t->string('locale', 10)->default('en');
            $t->string('client_name', 120)->nullable();
            $t->json('brief');
            $t->json('theme');
            $t->string('hosting_provider', 20)->nullable(); // simulated | netlify
            $t->string('hosting_site_id', 120)->nullable();
            $t->text('encrypted_hosting_token')->nullable();
            $t->string('hosting_key_version', 20)->nullable();
            $t->string('staging_url', 255)->nullable();
            $t->uuid('live_release_id')->nullable();
            $t->string('health_status', 20)->nullable(); // ok | down
            $t->string('health_error', 255)->nullable();
            $t->timestamp('health_checked_at')->nullable();
            $t->string('maintenance_plan', 20)->default('none'); // none | monthly | quarterly
            $t->date('next_review_on')->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['workspace_id', 'created_at']);
        });

        Schema::create('website_pages', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $t->string('path', 160);
            $t->string('title', 120);
            $t->unsignedInteger('position')->default(0);
            $t->boolean('in_nav')->default(true);
            $t->string('status', 20)->default('draft'); // draft | in_review | changes_requested | approved
            $t->uuid('current_revision_id')->nullable();
            $t->uuid('approved_revision_id')->nullable();
            $t->string('review_note', 1000)->nullable();
            $t->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->unique(['project_id', 'path']);
        });

        Schema::create('website_page_revisions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('page_id')->constrained('website_pages')->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->string('title', 120);
            $t->json('sections');
            $t->json('seo');
            $t->string('note', 255)->nullable();
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['page_id', 'number']);
        });

        Schema::create('website_redirects', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $t->string('from_path', 160);
            $t->string('to', 500);
            $t->unsignedSmallInteger('status_code')->default(301);
            $t->timestamps();
            $t->unique(['project_id', 'from_path']);
        });

        Schema::create('website_forms', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $t->string('name', 120);
            $t->json('fields');
            $t->string('consent_text', 600)->nullable();
            $t->string('success_message', 300);
            $t->string('status', 20)->default('active'); // active | closed
            $t->timestamps();
        });

        Schema::create('website_form_submissions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $t->foreignUuid('form_id')->constrained('website_forms')->cascadeOnDelete();
            $t->text('data'); // encrypted JSON
            $t->boolean('consent_given')->default(false);
            $t->string('consent_text', 600)->nullable();
            $t->string('status', 20)->default('new'); // new | read | spam | archived
            $t->string('ip_hash', 64)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['form_id', 'created_at']);
            $t->index(['workspace_id', 'status']);
        });

        Schema::create('website_domains', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $t->string('hostname', 253)->unique();
            $t->string('status', 20)->default('pending'); // pending | verified | active | failed
            $t->text('encrypted_token');
            $t->timestamp('token_expires_at');
            $t->timestamp('verified_at')->nullable();
            $t->string('ssl_status', 20)->default('none'); // none | pending | issued | failed
            $t->boolean('is_primary')->default(false);
            $t->string('last_error', 255)->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->timestamps();
        });

        Schema::create('website_releases', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->string('provider', 20);
            $t->string('status', 20)->default('building'); // building | deploying | ready | failed
            $t->string('provider_deploy_id', 120)->nullable();
            $t->string('url', 255)->nullable();
            $t->string('storage_key', 255);
            $t->string('checksum_sha256', 64);
            $t->unsignedBigInteger('size_bytes');
            $t->json('manifest'); // [{path, sha256, size}]
            $t->json('redirects');
            $t->json('pages'); // [{page_id, path, revision_id, revision_number}]
            $t->json('findings'); // warnings accepted at release time
            $t->string('note', 255)->nullable();
            $t->string('error', 255)->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('ready_at')->nullable();
            $t->timestamps();
            $t->unique(['project_id', 'number']);
        });

        Schema::create('website_release_events', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $t->foreignUuid('release_id')->constrained('website_releases')->cascadeOnDelete();
            $t->string('type', 30); // created | deployed | failed | rolled_back
            $t->string('message', 255);
            $t->string('reason', 500)->nullable();
            $t->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['project_id', 'created_at']);
        });

        Schema::create('website_milestones', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('project_id')->constrained('website_projects')->cascadeOnDelete();
            $t->string('title', 160);
            $t->date('due_on')->nullable();
            $t->string('status', 20)->default('open'); // open | done
            $t->timestamp('done_at')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['website_milestones', 'website_release_events', 'website_releases', 'website_domains', 'website_form_submissions', 'website_forms', 'website_redirects', 'website_page_revisions', 'website_pages', 'website_projects'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
