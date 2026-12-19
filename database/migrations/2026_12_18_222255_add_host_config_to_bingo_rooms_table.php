<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bingo_rooms', function (Blueprint $table) {
            if (! Schema::hasColumn('bingo_rooms', 'host_config')) {
                $table->json('host_config')->nullable()->after('flyer_config');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bingo_rooms', function (Blueprint $table) {
            //
        });
    }
};
