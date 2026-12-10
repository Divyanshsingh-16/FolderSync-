<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 255);
            $table->unsignedBigInteger('storage_bytes');
            $table->unsignedInteger('max_devices');
            $table->unsignedInteger('max_backup_sets');
            $table->unsignedInteger('retention_days');
            $table->decimal('price', 18, 2);
            $table->char('currency', 3);
            $table->string('interval', 16);
            $table->json('features');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
