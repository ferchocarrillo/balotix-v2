<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pqrs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('subject'); // Asunto
            $table->string('type'); // Petición, Queja, Reclamo, Sugerencia, Bug
            $table->text('description'); // Detalle o mensaje
            $table->string('status')->default('pendiente'); // pendiente, en_revision, resuelto, cerrado
            $table->text('admin_response')->nullable(); // Respuesta del administrador
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pqrs');
    }
};
