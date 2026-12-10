<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('snapshot_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('snapshot_id')->constrained('backup_snapshots')->cascadeOnDelete();
            $table->foreignId('chunk_id')->constrained('storage_chunks')->restrictOnDelete();
            $table->unsignedBigInteger('plain_size');
            $table->timestamps();

            $table->unique(['snapshot_id', 'chunk_id']);
            $table->index(['tenant_id', 'chunk_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('snapshot_chunks');
    }
};
