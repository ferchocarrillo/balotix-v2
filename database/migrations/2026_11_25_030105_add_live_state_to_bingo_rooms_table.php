<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bingo_rooms', function (Blueprint $table) {
            if (!Schema::hasColumn('bingo_rooms', 'drawn_balls')) {
                $table->json('drawn_balls')->nullable()->after('status');
            }
            if (!Schema::hasColumn('bingo_rooms', 'winner_summary')) {
                $table->json('winner_summary')->nullable()->after('drawn_balls');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bingo_rooms', function (Blueprint $table) {
            $table->dropColumn(['drawn_balls', 'winner_summary']);
        });
    }
};
