<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('referrer_id')->nullable()->after('role_id')->constrained('users')->nullOnDelete();
        });

        Schema::table('otp_challenges', function (Blueprint $table): void {
            $table->foreignId('referrer_id')->nullable()->after('name')->constrained('users')->nullOnDelete();
        });

        Schema::table('site_settings', function (Blueprint $table): void {
            $table->boolean('referral_program_enabled')->default(false)->after('seller_payouts_enabled');
            $table->unsignedSmallInteger('buyer_referral_basis_points')->default(250)->after('referral_program_enabled');
            $table->unsignedSmallInteger('seller_referral_basis_points')->default(250)->after('buyer_referral_basis_points');
        });

        Schema::create('referral_rewards', function (Blueprint $table): void {
            $table->id();
            $table->string('public_id')->unique();
            $table->foreignId('sale_earning_id')->constrained('sale_earnings')->restrictOnDelete();
            $table->foreignId('referrer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('referred_user_id')->constrained('users')->restrictOnDelete();
            $table->string('side', 12);
            $table->unsignedSmallInteger('basis_points');
            $table->unsignedBigInteger('amount_paise');
            $table->string('currency', 8)->default('INR');
            $table->string('payment_environment', 8)->default('test');
            $table->string('status', 24)->default('pending');
            $table->timestamp('available_at')->nullable();
            $table->json('calculation_snapshot');
            $table->timestamps();

            $table->unique(['sale_earning_id', 'side']);
            $table->index(['referrer_id', 'payment_environment', 'status'], 'referral_rewards_referrer_status_idx');
        });

        Schema::table('seller_ledger_entries', function (Blueprint $table): void {
            $table->foreignId('referral_reward_id')->nullable()->after('sale_earning_id')->constrained('referral_rewards')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('seller_ledger_entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referral_reward_id');
        });

        Schema::dropIfExists('referral_rewards');

        Schema::table('site_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'referral_program_enabled',
                'buyer_referral_basis_points',
                'seller_referral_basis_points',
            ]);
        });

        Schema::table('otp_challenges', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referrer_id');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referrer_id');
        });
    }
};
