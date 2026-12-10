<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tally_company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('daily_count')->default(7);
            $table->unsignedInteger('weekly_count')->default(4);
            $table->unsignedInteger('monthly_count')->default(12);
            $table->unsignedInteger('max_age_days')->default(365);
            $table->timestamps();

            $table->unique(['tenant_id', 'tally_company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_policies');
    }
};
