<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('site_settings')->update([
            'buyer_gst_enabled' => true,
            'buyer_gst_basis_points' => 1800,
            'tdh_tax_state_code' => '24',
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Tax settings are operational data and are intentionally not reverted.
    }
};
