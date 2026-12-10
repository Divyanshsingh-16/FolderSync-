<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folder_configs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 255);
            $table->text('path');
            $table->string('mode', 16)->default('backup');
            $table->json('include_rules')->nullable();
            $table->json('exclude_rules')->nullable();
            $table->json('extension_filters')->nullable();
            $table->string('conflict_policy', 32)->default('fail');
            $table->boolean('enabled')->default(true);
            $table->string('cron_expression', 100)->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->json('last_synced_manifest_json')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'mode']);
            $table->index(['tenant_id', 'enabled', 'next_run_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('folder_configs');
    }
};
