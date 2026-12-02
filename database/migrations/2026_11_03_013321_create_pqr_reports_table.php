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
        Schema::create('pqr_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('tipo'); // 'sugerencia', 'queja', 'reclamo', 'bug'
            $table->string('titulo');
            $table->text('descripcion');
            $table->string('estado')->default('pendiente'); // 'pendiente', 'en_revision', 'resuelto', 'rechazado'
            $table->text('observacion_moderador')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pqr_reports');
    }
};
