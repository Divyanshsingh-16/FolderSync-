<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folder_deletions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('folder_config_id')->constrained()->cascadeOnDelete();
            $table->string('relative_path', 2048);
            $table->string('sha256', 64)->nullable();
            $table->timestamp('detected_at');
            $table->string('decision', 16)->default('preserved');
            $table->timestamps();

            $table->index(['tenant_id', 'folder_config_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('folder_deletions');
    }
};
