<?php

namespace Tests\Feature;

use App\Models\ReferralReward;
use App\Models\SaleEarning;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\ReferralRewardService;
use App\Services\SellerEarningReleaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferralProgramTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_sale_can_reward_both_referrers_without_reducing_the_seller_share(): void
    {
        $this->seed(\Database\Seeders\NotificationTemplateSeeder::class);
        $buyerReferrer = User::factory()->create();
        $sellerReferrer = User::factory()->create();
        $buyer = User::factory()->create(['referrer_id' => $buyerReferrer->id]);
        $seller = User::factory()->create(['referrer_id' => $sellerReferrer->id]);
        SiteSetting::current()->update([
            'referral_program_enabled' => true,
            'buyer_referral_basis_points' => 250,
            'seller_referral_basis_points' => 250,
        ]);
        SiteSetting::forgetCache();

        $earning = SaleEarning::query()->create([
            'seller_id' => $seller->id,
            'buyer_id' => $buyer->id,
            'item_type' => 'design',
            'item_id' => 123,
            'item_public_id' => 'design_referral_test',
            'item_name' => 'Referral Test',
            'currency' => 'INR',
            'payment_environment' => 'test',
            'taxable_amount_paise' => 10000,
            'buyer_gst_paise' => 0,
            'buyer_paid_paise' => 10000,
            'commission_basis_points' => 2500,
            'commission_paise' => 2500,
            'seller_gross_paise' => 7500,
            'commission_gst_paise' => 0,
            'tds_paise' => 0,
            'gst_tcs_paise' => 0,
            'provider_fee_paise' => 0,
            'refund_paise' => 0,
            'seller_net_paise' => 7500,
            'status' => 'pending',
            'available_at' => now()->addWeek(),
            'calculation_snapshot' => [],
        ]);

        app(ReferralRewardService::class)->createForSaleEarning($earning, 'purchase_referral_test');

        $this->assertSame(2, ReferralReward::query()->count());
        $this->assertDatabaseHas('referral_rewards', [
            'sale_earning_id' => $earning->id,
            'referrer_id' => $buyerReferrer->id,
            'referred_user_id' => $buyer->id,
            'side' => 'buyer',
            'amount_paise' => 250,
        ]);
        $this->assertDatabaseHas('referral_rewards', [
            'sale_earning_id' => $earning->id,
            'referrer_id' => $sellerReferrer->id,
            'referred_user_id' => $seller->id,
            'side' => 'seller',
            'amount_paise' => 250,
        ]);
        $this->assertSame(7500, $earning->seller_net_paise);
        $this->assertSame(250, (int) $buyerReferrer->sellerLedgerEntries()->where('balance_bucket', 'pending')->sum('amount_paise'));
        $this->assertSame(250, (int) $sellerReferrer->sellerLedgerEntries()->where('balance_bucket', 'pending')->sum('amount_paise'));

        $earning->update(['available_at' => now()]);
        $this->assertTrue(app(SellerEarningReleaseService::class)->release($earning->id, 'test'));
        $this->assertSame(2, ReferralReward::query()->where('status', 'available')->count());
        $this->assertSame('referral_earning', $buyerReferrer->appNotifications()->sole()->event_key);
        $this->assertSame('referral_earning', $sellerReferrer->appNotifications()->sole()->event_key);
        $this->assertSame(0, (int) $buyerReferrer->sellerLedgerEntries()->where('balance_bucket', 'pending')->sum('amount_paise'));
        $this->assertSame(250, (int) $buyerReferrer->sellerLedgerEntries()->where('balance_bucket', 'available')->sum('amount_paise'));
    }
}
