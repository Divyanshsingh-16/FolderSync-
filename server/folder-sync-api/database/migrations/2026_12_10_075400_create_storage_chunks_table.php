<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('sha256', 64);
            $table->unsignedBigInteger('plain_size');
            $table->unsignedBigInteger('stored_size');
            $table->string('compression', 16)->default('zstd');
            $table->string('state', 32)->default('stored');
            $table->unsignedInteger('ref_count')->default(0);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('corrupt_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'sha256']);
            $table->index(['tenant_id', 'state', 'ref_count', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_chunks');
    }
};
