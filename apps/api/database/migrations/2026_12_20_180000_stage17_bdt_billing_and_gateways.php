<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkout_sessions', function (Blueprint $table): void {
            $table->string('currency', 3)->default('USD')->after('pack_key');
            $table->unsignedBigInteger('amount')->nullable()->after('currency');
            $table->string('gateway_reference', 120)->nullable()->after('gateway_session_id');
            $table->index(['gateway', 'gateway_reference'], 'checkout_sessions_gateway_ref_idx');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->string('currency', 3)->default('USD')->after('gateway');
            $table->boolean('auto_renew')->default(true)->after('cancel_at_period_end');
            $table->timestamp('renewal_reminded_at')->nullable()->after('grace_ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['currency', 'auto_renew', 'renewal_reminded_at']);
        });

        Schema::table('checkout_sessions', function (Blueprint $table): void {
            $table->dropIndex('checkout_sessions_gateway_ref_idx');
            $table->dropColumn(['currency', 'amount', 'gateway_reference']);
        });
    }
};
