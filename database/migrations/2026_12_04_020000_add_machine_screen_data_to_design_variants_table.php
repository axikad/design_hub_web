<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('design_variants', function (Blueprint $table) {
            $table->json('machine_screen_data')->nullable()->after('image_name');
        });
    }

    public function down(): void
    {
        Schema::table('design_variants', function (Blueprint $table) {
            $table->dropColumn('machine_screen_data');
        });
    }
};
