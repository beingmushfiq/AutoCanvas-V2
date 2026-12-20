<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_internal_notes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['workspace_id', 'conversation_id'], 'wa_notes_ws_conv_idx');
        });

        Schema::create('whatsapp_saved_replies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->string('shortcut', 40)->nullable();
            $table->text('body');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['workspace_id', 'title'], 'wa_saved_replies_ws_title_idx');
        });

        Schema::table('whatsapp_flows', function (Blueprint $table): void {
            $table->json('business_hours')->nullable()->after('steps');
        });

        Schema::table('whatsapp_messages', function (Blueprint $table): void {
            $table->string('media_url', 2048)->nullable()->after('body');
            $table->json('interactive')->nullable()->after('media_url');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table): void {
            $table->dropColumn(['media_url', 'interactive']);
        });

        Schema::table('whatsapp_flows', function (Blueprint $table): void {
            $table->dropColumn('business_hours');
        });

        Schema::dropIfExists('whatsapp_saved_replies');
        Schema::dropIfExists('whatsapp_internal_notes');
    }
};
