<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->text('description')->nullable();
            $table->string('website_url', 2048)->nullable();
            $table->string('category', 120)->nullable();
            $table->string('primary_locale', 16)->default('en');
            $table->string('timezone', 64)->default('UTC');
            $table->string('status', 20)->default('active'); // active | archived
            $table->uuid('approved_profile_version_id')->nullable();
            $table->uuid('logo_asset_id')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['workspace_id', 'slug']);
            $table->index(['workspace_id', 'status', 'name']);
        });

        // Immutable once approved: AI and content jobs reference a specific version id.
        Schema::create('brand_profile_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('brand_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 20); // draft | approved | superseded
            $table->unsignedInteger('revision')->default(1);
            $table->json('profile');
            $table->char('checksum', 64);
            $table->string('change_summary', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['brand_id', 'version']);
            $table->index(['brand_id', 'status']);
        });

        Schema::create('media_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            // Opaque, tenant-prefixed key; never derived from the user's filename.
            $table->string('storage_key', 255)->unique();
            $table->string('filename', 255);
            $table->string('declared_mime', 100);
            $table->string('mime_type', 100)->nullable(); // sniffed from content
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->char('checksum_sha256', 64)->nullable();
            $table->text('alt_text')->nullable();
            $table->string('rights_status', 20)->default('owned');
            $table->string('status', 20)->default('pending'); // pending | processing | ready | rejected | failed
            $table->string('failure_reason', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['workspace_id', 'deleted_at', 'created_at']);
            $table->index(['workspace_id', 'brand_id']);
        });

        Schema::create('media_renditions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('media_asset_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40); // thumbnail
            $table->string('storage_key', 255)->unique();
            $table->string('mime_type', 100);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedBigInteger('size_bytes');
            $table->timestamps();

            $table->unique(['media_asset_id', 'type']);
        });

        Schema::table('brands', function (Blueprint $table) {
            $table->foreign('approved_profile_version_id')->references('id')->on('brand_profile_versions')->nullOnDelete();
            $table->foreign('logo_asset_id')->references('id')->on('media_assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('brands', function (Blueprint $table) {
            $table->dropForeign(['approved_profile_version_id']);
            $table->dropForeign(['logo_asset_id']);
        });
        Schema::dropIfExists('media_renditions');
        Schema::dropIfExists('media_assets');
        Schema::dropIfExists('brand_profile_versions');
        Schema::dropIfExists('brands');
    }
};
