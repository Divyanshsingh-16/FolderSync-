<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('grace_until')->nullable()->after('trial_ends_at');
            $table->timestamp('canceled_at')->nullable()->after('cancel_at_period_end');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('subscription_id')->constrained()->nullOnDelete();
            $table->string('provider_event_id', 255)->nullable()->after('provider_payment_id');
            $table->text('failure_reason')->nullable()->after('method');
            $table->timestamp('period_start')->nullable()->after('paid_at');
            $table->timestamp('period_end')->nullable()->after('period_start');
            $table->unique(['provider', 'provider_event_id'], 'payments_provider_event_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_provider_event_unique');
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn(['provider_event_id', 'failure_reason', 'period_start', 'period_end']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['grace_until', 'canceled_at']);
        });
    }
};
