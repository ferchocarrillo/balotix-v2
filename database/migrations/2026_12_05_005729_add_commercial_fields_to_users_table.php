<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('commercial_approval_status', 40)->default('no_solicitado')->after('remember_token');
            $table->string('commercial_full_name', 150)->nullable()->after('commercial_approval_status');
            $table->string('commercial_document_number', 30)->nullable()->after('commercial_full_name');
            $table->string('commercial_location', 120)->nullable()->after('commercial_document_number');
            $table->string('commercial_contact_email', 150)->nullable()->after('commercial_location');
            $table->string('commercial_contact_whatsapp', 30)->nullable()->after('commercial_contact_email');
            $table->string('commercial_channel', 255)->nullable()->after('commercial_contact_whatsapp');
            $table->string('commercial_frequency', 100)->nullable()->after('commercial_channel');
            $table->string('commercial_id_document_path', 255)->nullable()->after('commercial_frequency');
            $table->timestamp('commercial_terms_accepted_at')->nullable()->after('commercial_id_document_path');
            $table->timestamp('commercial_email_verified_at')->nullable()->after('commercial_terms_accepted_at');
            $table->timestamp('commercial_whatsapp_verified_at')->nullable()->after('commercial_email_verified_at');
            $table->unsignedBigInteger('wallet_balance')->default(0)->after('commercial_whatsapp_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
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
                'wallet_balance',
            ]);
        });
    }
};
