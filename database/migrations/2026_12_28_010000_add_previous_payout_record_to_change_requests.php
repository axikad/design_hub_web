<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seller_payout_change_requests', function (Blueprint $table): void {
            $table->longText('previous_payout_record')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('seller_payout_change_requests', function (Blueprint $table): void {
            $table->dropColumn('previous_payout_record');
        });
    }
};
