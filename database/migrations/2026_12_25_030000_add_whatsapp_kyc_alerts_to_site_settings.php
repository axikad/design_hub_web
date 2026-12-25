<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->boolean('whatsapp_kyc_enabled')->default(false);
            $table->text('whatsapp_kyc_recipient')->nullable();
            $table->string('whatsapp_kyc_template', 120)->default('tdh_kyc_review_alert');
            $table->string('whatsapp_kyc_language', 20)->default('en');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_kyc_enabled', 'whatsapp_kyc_recipient', 'whatsapp_kyc_template', 'whatsapp_kyc_language']);
        });
    }
};
