<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bingo_lobby_ads', function (Blueprint $table) {
            $table->id();
            // Null = comercial global de Balotix / servicios; con ID = patrocinador exclusivo de esa sala
            $table->foreignId('bingo_room_id')->nullable()->constrained('bingo_rooms')->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('sponsor_name', 100)->default('Balotix Oficial');
            $table->enum('category', ['platform', 'service', 'sponsor'])->default('platform');
            $table->string('video_path')->nullable(); // Archivo MP4/WebM subido en storage/public
            $table->string('video_url')->nullable();  // O enlace externo MP4
            $table->string('cta_label', 60)->nullable();
            $table->string('cta_url')->nullable();
            $table->unsignedSmallInteger('duration_seconds')->default(45);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('impressions_count')->default(0);
            $table->unsignedBigInteger('clicks_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bingo_lobby_ads');
    }
};
