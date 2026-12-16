<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('creator_share_basis_points')->default(8000)->after('non_gst_seller_commission_basis_points');
            $table->unsignedSmallInteger('tdh_margin_basis_points')->default(2000)->after('creator_share_basis_points');
        });

        DB::table('site_settings')->update([
            'creator_share_basis_points' => 8000,
            'tdh_margin_basis_points' => 2000,
            // Keep the current calculation path aligned until the principal-reseller engine replaces these legacy columns.
            'platform_commission_basis_points' => 2000,
            'gst_seller_commission_basis_points' => 2000,
            'non_gst_seller_commission_basis_points' => 2000,
        ]);
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn(['creator_share_basis_points', 'tdh_margin_basis_points']);
        });
    }
};
