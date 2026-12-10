<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folder_sync_conflicts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('folder_config_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sync_run_id')->constrained('folder_sync_runs')->cascadeOnDelete();
            $table->string('relative_path', 2048);
            $table->string('local_sha256', 64)->nullable();
            $table->string('remote_sha256', 64)->nullable();
            $table->timestamp('local_modified_at')->nullable();
            $table->timestamp('remote_modified_at')->nullable();
            $table->string('resolution', 32)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'resolution']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('folder_sync_conflicts');
    }
};
