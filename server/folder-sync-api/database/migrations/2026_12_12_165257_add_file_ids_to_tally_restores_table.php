<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tally_restores', function (Blueprint $table) {
            $table->json('file_ids_json')->nullable()->after('target_path');
        });
    }

    public function down(): void
    {
        Schema::table('tally_restores', function (Blueprint $table) {
            $table->dropColumn('file_ids_json');
        });
    }
};
