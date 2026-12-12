<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backup_jobs', function (Blueprint $table) {
            $table->foreignId('tally_company_id')->nullable()->after('device_id')->constrained()->nullOnDelete();
            $table->string('source_type', 16)->default('folder')->after('name');
            $table->string('capture_method', 32)->default('plain_folder')->after('source_type');
            $table->boolean('tally_closed_attested')->default(false)->after('capture_method');
            $table->boolean('activity_detected')->default(false)->after('tally_closed_attested');
            $table->foreignId('backup_schedule_id')->nullable()->after('tally_company_id')->constrained()->nullOnDelete();
        });

        Schema::table('backup_snapshots', function (Blueprint $table) {
            $table->foreignId('tally_company_id')->nullable()->after('backup_job_id')->constrained()->nullOnDelete();
            $table->string('capture_method', 32)->default('plain_folder')->after('chunk_count');
            $table->string('consistency_note', 255)->nullable()->after('capture_method');
            $table->string('tally_version', 50)->nullable()->after('consistency_note');
        });
    }

    public function down(): void
    {
        Schema::table('backup_snapshots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tally_company_id');
            $table->dropColumn(['capture_method', 'consistency_note', 'tally_version']);
        });

        Schema::table('backup_jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tally_company_id');
            $table->dropConstrainedForeignId('backup_schedule_id');
            $table->dropColumn([
                'source_type',
                'capture_method',
                'tally_closed_attested',
                'activity_detected',
            ]);
        });
    }
};
