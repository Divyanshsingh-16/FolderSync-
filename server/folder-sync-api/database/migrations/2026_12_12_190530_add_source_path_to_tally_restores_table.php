<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tally_restores', function (Blueprint $table) {
            $table->text('source_path')->nullable()->after('target_path');
        });
    }

    public function down(): void
    {
        Schema::table('tally_restores', function (Blueprint $table) {
            $table->dropColumn('source_path');
        });
    }
};
