<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registered_by')->constrained('users')->restrictOnDelete();
            $table->string('name', 255);
            $table->string('os_version', 100)->nullable();
            $table->string('client_version', 50)->nullable();
            $table->string('machine_fingerprint_hash', 64);
            $table->string('status', 32)->default('active');
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'machine_fingerprint_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
