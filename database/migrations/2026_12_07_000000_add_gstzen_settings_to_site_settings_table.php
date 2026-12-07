<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->boolean('gstzen_enabled')->default(false)->after('whatsapp_api_version');
            $table->text('gstzen_api_token')->nullable()->after('gstzen_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn(['gstzen_enabled', 'gstzen_api_token']);
        });
    }
};
