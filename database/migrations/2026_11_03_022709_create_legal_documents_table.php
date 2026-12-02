<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title'); // Ej. Términos y Condiciones v1.0
            $table->string('type')->default('terminos'); // terminos, privacidad, etc.
            $table->string('file_path'); // Ruta del archivo PDF en storage
            $table->boolean('is_active')->default(true); // Documento activo actual
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_documents');
    }
};
