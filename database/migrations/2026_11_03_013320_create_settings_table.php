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
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->string('site_name')->default('Portal Boilerplate');
            $table->string('logo_path')->nullable();
            $table->string('favicon_path')->nullable();
            $table->json('colors')->nullable();
            $table->json('typography')->nullable();
            $table->json('views_config')->nullable();
            $table->json('modules_status')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
