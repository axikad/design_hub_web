<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->boolean('whatsapp_otp_enabled')->default(false)->after('duplicate_image_similarity');
            $table->text('whatsapp_access_token')->nullable()->after('whatsapp_otp_enabled');
            $table->string('whatsapp_phone_number_id', 100)->nullable()->after('whatsapp_access_token');
            $table->string('whatsapp_otp_template_name', 120)->nullable()->after('whatsapp_phone_number_id');
            $table->string('whatsapp_otp_template_language', 20)->default('en')->after('whatsapp_otp_template_name');
            $table->string('whatsapp_api_version', 20)->default('v24.0')->after('whatsapp_otp_template_language');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn([
                'whatsapp_otp_enabled',
                'whatsapp_access_token',
                'whatsapp_phone_number_id',
                'whatsapp_otp_template_name',
                'whatsapp_otp_template_language',
                'whatsapp_api_version',
            ]);
        });
    }
};
