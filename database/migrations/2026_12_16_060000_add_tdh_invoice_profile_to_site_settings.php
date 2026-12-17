<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->string('tdh_legal_name')->nullable()->after('tdh_tax_state_code');
            $table->string('tdh_trade_name')->nullable()->after('tdh_legal_name');
            $table->string('tdh_gstin', 15)->nullable()->after('tdh_trade_name');
            $table->string('tdh_tax_address_line_1')->nullable()->after('tdh_gstin');
            $table->string('tdh_tax_address_line_2')->nullable()->after('tdh_tax_address_line_1');
            $table->string('tdh_tax_city', 120)->nullable()->after('tdh_tax_address_line_2');
            $table->string('tdh_tax_postal_code', 6)->nullable()->after('tdh_tax_city');
            $table->string('tdh_supply_sac', 12)->default('997333')->after('tdh_tax_postal_code');
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'tdh_legal_name',
                'tdh_trade_name',
                'tdh_gstin',
                'tdh_tax_address_line_1',
                'tdh_tax_address_line_2',
                'tdh_tax_city',
                'tdh_tax_postal_code',
                'tdh_supply_sac',
            ]);
        });
    }
};
