<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tally_companies', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained()->restrictOnDelete();
            $table->string('name', 255);
            $table->text('data_path');
            $table->string('tally_version', 50)->nullable();
            $table->string('preferred_capture_method', 32)->default('vss');
            $table->string('status', 32)->default('active');
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'device_id']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tally_companies');
    }
};
