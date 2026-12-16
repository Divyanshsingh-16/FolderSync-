<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tally_restores', function (Blueprint $table) {
            $table->integer('restored_files')->nullable()->after('verification_result');
        });
    }

    public function down(): void
    {
        Schema::table('tally_restores', function (Blueprint $table) {
            $table->dropColumn('restored_files');
        });
    }
};
