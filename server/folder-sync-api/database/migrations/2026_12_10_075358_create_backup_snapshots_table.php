<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_snapshots', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('backup_job_id')->constrained()->restrictOnDelete();
            $table->foreignId('parent_snapshot_id')->nullable()->constrained('backup_snapshots')->nullOnDelete();
            $table->string('manifest_sha256', 64);
            $table->string('manifest_path')->nullable();
            $table->unsignedBigInteger('manifest_size_bytes')->default(0);
            $table->unsignedBigInteger('total_bytes')->default(0);
            $table->unsignedBigInteger('stored_bytes')->default(0);
            $table->unsignedInteger('file_count')->default(0);
            $table->unsignedInteger('chunk_count')->default(0);
            $table->string('status', 32)->default('active');
            $table->boolean('legal_hold')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'backup_job_id', 'created_at']);
            $table->index(['tenant_id', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_snapshots');
    }
};
