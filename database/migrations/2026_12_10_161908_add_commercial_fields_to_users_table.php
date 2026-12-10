<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'demo_used_at')) {
                $table->timestamp('demo_used_at')->nullable();
            }
            if (!Schema::hasColumn('users', 'wallet_balance')) {
                $table->unsignedBigInteger('wallet_balance')->default(0);
            }
            if (!Schema::hasColumn('users', 'commercial_approval_status')) {
                $table->string('commercial_approval_status', 50)->default('no_solicitado');
            }
            if (!Schema::hasColumn('users', 'commercial_full_name')) {
                $table->string('commercial_full_name', 150)->nullable();
            }
            if (!Schema::hasColumn('users', 'commercial_document_number')) {
                $table->string('commercial_document_number', 30)->nullable();
            }
            if (!Schema::hasColumn('users', 'commercial_location')) {
                $table->string('commercial_location', 120)->nullable();
            }
            if (!Schema::hasColumn('users', 'commercial_contact_email')) {
                $table->string('commercial_contact_email', 150)->nullable();
            }
            if (!Schema::hasColumn('users', 'commercial_contact_whatsapp')) {
                $table->string('commercial_contact_whatsapp', 30)->nullable();
            }
            if (!Schema::hasColumn('users', 'commercial_channel')) {
                $table->string('commercial_channel', 255)->nullable();
            }
            if (!Schema::hasColumn('users', 'commercial_frequency')) {
                $table->string('commercial_frequency', 100)->nullable();
            }
            if (!Schema::hasColumn('users', 'commercial_id_document_path')) {
                $table->string('commercial_id_document_path', 255)->nullable();
            }
            if (!Schema::hasColumn('users', 'commercial_terms_accepted_at')) {
                $table->timestamp('commercial_terms_accepted_at')->nullable();
            }
            if (!Schema::hasColumn('users', 'commercial_email_verified_at')) {
                $table->timestamp('commercial_email_verified_at')->nullable();
            }
            if (!Schema::hasColumn('users', 'commercial_whatsapp_verified_at')) {
                $table->timestamp('commercial_whatsapp_verified_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $columns = [
                'demo_used_at',
                'wallet_balance',
                'commercial_approval_status',
                'commercial_full_name',
                'commercial_document_number',
                'commercial_location',
                'commercial_contact_email',
                'commercial_contact_whatsapp',
                'commercial_channel',
                'commercial_frequency',
                'commercial_id_document_path',
                'commercial_terms_accepted_at',
                'commercial_email_verified_at',
                'commercial_whatsapp_verified_at',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
