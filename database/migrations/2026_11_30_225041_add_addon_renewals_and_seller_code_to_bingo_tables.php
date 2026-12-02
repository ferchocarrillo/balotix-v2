<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bingo_rooms') && ! Schema::hasColumn('bingo_rooms', 'addon_renewals_count')) {
            Schema::table('bingo_rooms', function (Blueprint $table) {
                $table->unsignedTinyInteger('addon_renewals_count')->default(0)->after('max_rounds_allowed');
                $table->string('pending_addon_reference')->nullable()->after('payment_reference');
                $table->json('pending_addon_payload')->nullable()->after('pending_addon_reference');
            });
        }

        if (Schema::hasTable('bingo_card_orders') && ! Schema::hasColumn('bingo_card_orders', 'seller_code')) {
            Schema::table('bingo_card_orders', function (Blueprint $table) {
                $table->string('seller_code', 60)->nullable()->index()->after('transaction_reference');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bingo_rooms') && Schema::hasColumn('bingo_rooms', 'addon_renewals_count')) {
            Schema::table('bingo_rooms', function (Blueprint $table) {
                $table->dropColumn(['addon_renewals_count', 'pending_addon_reference', 'pending_addon_payload']);
            });
        }

        if (Schema::hasTable('bingo_card_orders') && Schema::hasColumn('bingo_card_orders', 'seller_code')) {
            Schema::table('bingo_card_orders', function (Blueprint $table) {
                $table->dropColumn('seller_code');
            });
        }
    }
};
