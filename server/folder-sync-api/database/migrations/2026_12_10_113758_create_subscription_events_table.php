<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('type', 64);
            $table->json('payload_json')->nullable();
            $table->string('provider', 32)->nullable();
            $table->string('provider_event_id', 255)->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_event_id'], 'subscription_events_provider_event_unique');
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_events');
    }
};
