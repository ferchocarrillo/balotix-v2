<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bingo_card_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bingo_room_id')->constrained('bingo_rooms')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            // Datos del jugador
            $table->string('player_name', 120);
            $table->string('player_phone', 30);

            // Detalle comercial del pedido
            $table->unsignedTinyInteger('cards_quantity')->default(1);
            $table->decimal('amount', 12, 2)->default(0);      // Valor total de la orden
            $table->decimal('paid_amount', 12, 2)->default(0); // Valor abonado/pagado hasta el momento
            $table->enum('payment_method', [
                'por_definir',
                'nequi',
                'daviplata',
                'transferencia',
                'efectivo',
                'cortesia',
                'wompi',
            ])->default('por_definir');
            $table->string('transaction_reference', 150)->nullable();
            $table->string('receipt_path')->nullable();

            // Flujo de verificación en caja
            $table->enum('status', ['pending', 'partial', 'approved', 'rejected'])->default('pending');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('rejection_reason')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bingo_card_orders');
    }
};
