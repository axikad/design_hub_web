<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_payout_accounts', function (Blueprint $table): void {
            $table->text('upi_id_encrypted')->nullable()->after('bank_name');
        });

        Schema::table('seller_payout_change_requests', function (Blueprint $table): void {
            $table->text('upi_id_encrypted')->nullable()->after('bank_name');
        });
    }

    public function down(): void
    {
        Schema::table('seller_payout_change_requests', function (Blueprint $table): void {
            $table->dropColumn('upi_id_encrypted');
        });

        Schema::table('seller_payout_accounts', function (Blueprint $table): void {
            $table->dropColumn('upi_id_encrypted');
        });
    }
};
