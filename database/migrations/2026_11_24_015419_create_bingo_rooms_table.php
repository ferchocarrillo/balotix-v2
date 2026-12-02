<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bingo_rooms', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique(); // Identificador público para canales Reverb y enlaces
            $table->string('code', 10)->unique(); // Código corto (ej: BLX-8492)
            $table->string('name'); // Nombre interno o del evento

            // Propietario y operador asignado
            $table->foreignId('created_by')->constrained('users'); // Super Admin creador
            $table->foreignId('admin_id')->constrained('users');   // Administrador que opera la sala

            // Modalidad de facturación y límites (Comercial vs Autoconsumo)
            $table->enum('billing_type', ['paid', 'internal', 'courtesy'])->default('paid');
            $table->unsignedInteger('purchased_rooms')->default(1);
            $table->unsignedInteger('max_cards_allowed')->nullable(); // Null = ilimitado (Autoconsumo)
            $table->unsignedInteger('max_rounds_allowed')->nullable();
            $table->unsignedInteger('max_players_allowed')->nullable();
            $table->decimal('calculated_price', 12, 2)->default(0);

            // Control de pago de la plataforma SaaS (Wompi / Manual / Exento)
            $table->enum('payment_status', ['pending', 'approved', 'rejected', 'exempt'])->default('pending');
            $table->string('payment_reference')->unique()->nullable(); // Referencia enviada a Wompi
            $table->string('wompi_reference')->nullable();
            $table->string('wompi_transaction_id')->nullable();
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->string('manual_payment_note')->nullable(); // Por si se activa por transferencia/Nequi manual
            $table->timestamp('paid_at')->nullable();

            // Datos comerciales del evento (para jugadores, Control de Recaudo y Flyer)
            $table->boolean('enable_collection_control')->default(false); // Activa caja externa, punto de equilibrio y reporte de pagos
            $table->decimal('prize_amount', 12, 2)->nullable(); // Ej: 1000000.00 (Meta punto de equilibrio)
            $table->string('prize_description')->nullable(); // Ej: "$1.000.000 COP en efectivo + Secos"
            $table->decimal('card_price', 10, 2)->default(0); // Valor unitario del cartón al público
            $table->string('promo_pack_text')->nullable(); // Ej: "4 CARTONES x $20.000"

            // Configuración del Flyer IA + QR
            $table->string('flyer_headline')->nullable(); // Titular generado por Gemini
            $table->text('flyer_whatsapp_copy')->nullable(); // Texto promocional listo para WhatsApp
            $table->string('flyer_theme')->default('gold_red'); // Plantilla visual seleccionada
            $table->string('flyer_bg_path')->nullable(); // Ruta si se subió o generó fondo
            $table->json('flyer_config')->nullable(); // Tipografía, disposición, colores a medida y contraste

            // Configuración técnica del juego
            $table->enum('ball_type', ['75', '90'])->default('75');
            $table->json('winning_patterns')->nullable(); // Figuras activas (línea, L, X, tabla llena)
            $table->enum('status', ['pending_payment', 'ready', 'live', 'finished', 'cancelled'])->default('pending_payment');
            $table->timestamp('scheduled_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bingo_rooms');
    }
};
