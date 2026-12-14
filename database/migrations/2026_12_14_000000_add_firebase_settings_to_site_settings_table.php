<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->boolean('firebase_notifications_enabled')->default(false)->after('gstzen_api_token');
            $table->longText('firebase_service_account')->nullable()->after('firebase_notifications_enabled');
            $table->string('firebase_project_id')->nullable()->after('firebase_service_account');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn([
                'firebase_notifications_enabled',
                'firebase_service_account',
                'firebase_project_id',
            ]);
        });
    }
};
