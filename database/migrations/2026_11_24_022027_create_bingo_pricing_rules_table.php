<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bingo_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->decimal('price_per_room', 10, 2)->default(20000);   // Valor por sala
            $table->decimal('price_per_card', 10, 2)->default(400);     // Valor por cartón
            $table->decimal('price_per_round', 10, 2)->default(10000);  // Valor por ronda
            $table->unsignedInteger('min_cards')->default(50);
            $table->unsignedInteger('min_rooms')->default(1);
            $table->unsignedInteger('min_rounds')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bingo_pricing_rules');
    }
};
