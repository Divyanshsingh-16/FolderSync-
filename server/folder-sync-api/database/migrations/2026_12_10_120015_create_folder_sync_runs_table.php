<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folder_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('folder_config_id')->constrained()->cascadeOnDelete();
            $table->string('status', 32)->default('pending');
            $table->string('direction', 16)->default('two_way');
            $table->string('snapshot_uuid', 64)->nullable();
            $table->json('plan_json')->nullable();
            $table->unsignedInteger('uploaded_files')->default(0);
            $table->unsignedInteger('downloaded_files')->default(0);
            $table->unsignedInteger('conflicts_count')->default(0);
            $table->unsignedInteger('deletions_preserved')->default(0);
            $table->string('error_code', 100)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'folder_config_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('folder_sync_runs');
    }
};
