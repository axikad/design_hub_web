<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->boolean('otp_test_mode_enabled')->default(false)->after('duplicate_image_similarity');
            $table->text('otp_test_code')->nullable()->after('otp_test_mode_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['otp_test_mode_enabled', 'otp_test_code']);
        });
    }
};
