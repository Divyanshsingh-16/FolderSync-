<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('snapshot_id')->constrained('backup_snapshots')->cascadeOnDelete();
            $table->string('path', 2048);
            $table->string('entry_type', 16)->default('file');
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->timestamp('modified_at')->nullable();
            $table->string('file_sha256', 64)->nullable();
            $table->unsignedInteger('chunk_count')->default(0);
            $table->json('chunks_json')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'snapshot_id']);
            $table->index(['tenant_id', 'file_sha256']);
        });

        DB::statement('ALTER TABLE `backup_files` ADD INDEX `backup_files_path_prefix` (`path`(191))');
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_files');
    }
};
