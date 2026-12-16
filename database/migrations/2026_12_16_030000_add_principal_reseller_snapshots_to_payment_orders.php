<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['payment_orders', 'folder_payment_orders', 'catalog_payment_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('pricing_model_version', 40)->default('legacy_v1')->after('payment_environment');
                $table->json('pricing_snapshot')->nullable()->after('pricing_model_version');
            });
        }
    }

    public function down(): void
    {
        foreach (['payment_orders', 'folder_payment_orders', 'catalog_payment_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn(['pricing_model_version', 'pricing_snapshot']);
            });
        }
    }
};
