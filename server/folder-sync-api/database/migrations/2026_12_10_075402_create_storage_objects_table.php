<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_objects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chunk_id')->constrained('storage_chunks')->cascadeOnDelete();
            $table->string('location', 16);
            $table->string('path_or_key');
            $table->string('state', 32)->default('pending');
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('checksum', 64)->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();

            $table->unique(['chunk_id', 'location']);
            $table->index(['tenant_id', 'location', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_objects');
    }
};
