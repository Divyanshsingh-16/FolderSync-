<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('backup_job_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('backup_snapshot_id')->nullable()->constrained('backup_snapshots')->nullOnDelete();
            $table->string('event_type', 100);
            $table->json('payload_json')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'event_type', 'created_at']);
            $table->index(['backup_job_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_events');
    }
};
