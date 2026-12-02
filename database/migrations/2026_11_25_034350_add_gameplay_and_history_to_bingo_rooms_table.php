<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bingo_rooms', function (Blueprint $table) {
            if (! Schema::hasColumn('bingo_rooms', 'draw_mode')) {
                $table->string('draw_mode', 20)->default('manual')->after('winning_patterns'); // manual | auto
            }
            if (! Schema::hasColumn('bingo_rooms', 'auto_draw_seconds')) {
                $table->unsignedTinyInteger('auto_draw_seconds')->default(5)->after('draw_mode');
            }
            if (! Schema::hasColumn('bingo_rooms', 'announcer_voice')) {
                $table->string('announcer_voice', 20)->default('female')->after('auto_draw_seconds'); // female | male
            }
            if (! Schema::hasColumn('bingo_rooms', 'current_round')) {
                $table->unsignedSmallInteger('current_round')->default(1)->after('max_rounds_allowed');
            }
            if (! Schema::hasColumn('bingo_rooms', 'rounds_history')) {
                $table->json('rounds_history')->nullable()->after('winner_summary');
            }
        });
    }

    public function down(): void
    {
        Schema::table('bingo_rooms', function (Blueprint $table) {
            $table->dropColumn([
                'draw_mode',
                'auto_draw_seconds',
                'announcer_voice',
                'current_round',
                'rounds_history',
            ]);
        });
    }
};
