<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buyer_billing_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('country_code', 2)->default('IN');
            $table->string('state_code', 2);
            $table->boolean('has_gstin')->default(false);
            $table->string('gstin', 15)->nullable()->index();
            $table->string('gstin_verification_status', 20)->default('not_provided');
            $table->string('legal_name')->nullable();
            $table->string('trade_name')->nullable();
            $table->string('address_line_1')->nullable();
            $table->string('address_line_2')->nullable();
            $table->string('city', 120)->nullable();
            $table->string('postal_code', 6)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        foreach (['payment_orders', 'folder_payment_orders', 'catalog_payment_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->json('buyer_billing_snapshot')->nullable()->after('tax_snapshot');
                $table->char('buyer_billing_hash', 64)->nullable()->after('buyer_billing_snapshot');
                $table->index('buyer_billing_hash');
            });
        }
    }

    public function down(): void
    {
        foreach (['payment_orders', 'folder_payment_orders', 'catalog_payment_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropIndex(['buyer_billing_hash']);
                $table->dropColumn(['buyer_billing_snapshot', 'buyer_billing_hash']);
            });
        }

        Schema::dropIfExists('buyer_billing_profiles');
    }
};
