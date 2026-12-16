<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->boolean('creator_gst_enabled')->default(true)->after('buyer_gst_basis_points');
            $table->unsignedSmallInteger('creator_gst_basis_points')->default(1800)->after('creator_gst_enabled');
            $table->string('creator_supply_sac', 12)->default('997333')->after('creator_gst_basis_points');
            $table->string('tdh_tax_state_code', 2)->default('24')->after('creator_supply_sac');
        });

        Schema::table('sale_earnings', function (Blueprint $table): void {
            $table->unsignedBigInteger('creator_supply_paise')->default(0)->after('seller_gross_paise');
            $table->boolean('creator_gst_registered')->default(false)->after('creator_supply_paise');
            $table->unsignedSmallInteger('creator_gst_basis_points')->default(0)->after('creator_gst_registered');
            $table->unsignedBigInteger('creator_gst_paise')->default(0)->after('creator_gst_basis_points');
            $table->unsignedBigInteger('creator_invoice_total_paise')->default(0)->after('creator_gst_paise');
            $table->unsignedBigInteger('creator_cgst_paise')->default(0)->after('creator_invoice_total_paise');
            $table->unsignedBigInteger('creator_sgst_paise')->default(0)->after('creator_cgst_paise');
            $table->unsignedBigInteger('creator_igst_paise')->default(0)->after('creator_sgst_paise');
            $table->string('creator_gst_supply_type', 20)->default('none')->after('creator_igst_paise');
            $table->string('creator_state_code', 2)->nullable()->after('creator_gst_supply_type');
            $table->string('tdh_state_code', 2)->nullable()->after('creator_state_code');
            $table->string('creator_supply_sac', 12)->nullable()->after('tdh_state_code');
        });
    }

    public function down(): void
    {
        Schema::table('sale_earnings', function (Blueprint $table): void {
            $table->dropColumn([
                'creator_supply_paise', 'creator_gst_registered', 'creator_gst_basis_points',
                'creator_gst_paise', 'creator_invoice_total_paise', 'creator_cgst_paise',
                'creator_sgst_paise', 'creator_igst_paise', 'creator_gst_supply_type',
                'creator_state_code', 'tdh_state_code', 'creator_supply_sac',
            ]);
        });

        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn(['creator_gst_enabled', 'creator_gst_basis_points', 'creator_supply_sac', 'tdh_tax_state_code']);
        });
    }
};
