<?php

declare(strict_types=1);

use App\Modules\Tenancy\Application\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cross-service growth orchestration (E18): plans that reference work in other modules by ID, and
 * a record-only ledger of estimated provider costs.
 */
return new class extends Migration
{
    public function up(): void
    {
        PermissionCatalog::sync(); // growth.manage

        Schema::create('growth_plans', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('goal', 1000)->nullable();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->string('status', 20)->default('planning'); // planning | active | done
            $t->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['workspace_id', 'status']);
        });

        Schema::create('growth_plan_items', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->foreignUuid('plan_id')->constrained('growth_plans')->cascadeOnDelete();
            $t->string('service', 30);
            $t->uuid('ref_id');
            $t->string('note', 300)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['plan_id', 'service', 'ref_id']);
        });

        Schema::create('provider_cost_entries', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $t->string('service', 30);
            $t->string('provider', 30);
            $t->string('item', 80);
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_cost_micros');
            $t->string('currency', 3);
            $t->boolean('estimated')->default(true);
            $t->boolean('simulated')->default(false);
            $t->string('source_type', 40);
            $t->uuid('source_id');
            $t->timestamp('occurred_at');
            $t->timestamps();
            $t->unique(['source_type', 'source_id', 'item']);
            $t->index(['workspace_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_cost_entries');
        Schema::dropIfExists('growth_plan_items');
        Schema::dropIfExists('growth_plans');
    }
};
