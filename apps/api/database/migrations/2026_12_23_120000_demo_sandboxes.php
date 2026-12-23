<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A demo workspace carries its expiry; every real workspace leaves this null.
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->timestamp('demo_expires_at')->nullable()->index();
        });

        Schema::create('demo_sandboxes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            // HMAC of the visitor's IP with the app key: enough to count sandboxes per visitor, not
            // enough to recover the address.
            $table->string('ip_hash', 64)->index();
            $table->string('locale', 8);
            $table->timestamp('expires_at')->index();
            // When the seeded data was finished: the checklist counts only what the visitor does after it.
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_sandboxes');
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropIndex(['demo_expires_at']);
            $table->dropColumn('demo_expires_at');
        });
    }
};
