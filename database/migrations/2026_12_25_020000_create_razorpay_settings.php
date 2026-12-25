<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('razorpay_settings', function (Blueprint $table) {
            $table->id();
            $table->string('active_mode', 4)->nullable();
            $table->text('test_credentials')->nullable();
            $table->text('live_credentials')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });
        DB::table('razorpay_settings')->insert(['id' => 1]);

        Schema::table('webhook_events', function (Blueprint $table) {
            $table->string('payment_environment', 4)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('webhook_events', function (Blueprint $table) {
            $table->dropIndex(['payment_environment']);
            $table->dropColumn('payment_environment');
        });
        Schema::dropIfExists('razorpay_settings');
    }
};
