<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('device_id')->nullable()->after('tenant_id')->constrained()->nullOnDelete();
            $table->index(['device_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign(['device_id']);
            $table->dropIndex(['device_id', 'created_at']);
            $table->dropColumn('device_id');
        });
    }
};
