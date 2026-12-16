<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\PaymentOrder;
use App\Models\Purchase;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\PrincipalResellerPricingService;
use App\Services\SaleEarningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrincipalResellerPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_splits_the_marketplace_price_using_the_configured_tdh_margin(): void
    {
        SiteSetting::current()->update([
            'creator_share_basis_points' => 8000,
            'tdh_margin_basis_points' => 2000,
        ]);
        SiteSetting::forgetCache();

        $pricing = app(PrincipalResellerPricingService::class)->calculate(10000);

        $this->assertSame('principal_reseller_v1', $pricing['pricingModelVersion']);
        $this->assertSame(10000, $pricing['marketplacePricePaise']);
        $this->assertSame(8000, $pricing['creatorShareBasisPoints']);
        $this->assertSame(8000, $pricing['creatorSharePaise']);
        $this->assertSame(2000, $pricing['tdhMarginBasisPoints']);
        $this->assertSame(2000, $pricing['tdhMarginPaise']);
    }

    public function test_it_snapshots_referral_rewards_as_deductions_from_the_tdh_margin(): void
    {
        SiteSetting::current()->update([
            'tdh_margin_basis_points' => 2000,
            'referral_program_enabled' => true,
            'buyer_referral_basis_points' => 250,
            'seller_referral_basis_points' => 250,
        ]);
        SiteSetting::forgetCache();

        $buyerReferrer = User::factory()->create(['status' => 'active']);
        $sellerReferrer = User::factory()->create(['status' => 'active']);
        $buyer = User::factory()->create(['referrer_id' => $buyerReferrer->id]);
        $seller = User::factory()->create(['referrer_id' => $sellerReferrer->id]);

        $snapshot = app(PrincipalResellerPricingService::class)->snapshot(
            10000,
            [
                'totalPayablePaise' => 11800,
                'taxes' => ['totalPaise' => 1800],
            ],
            $buyer,
            $seller,
        );

        $this->assertSame(500, $snapshot['referrals']['totalBasisPoints']);
        $this->assertSame(500, $snapshot['referrals']['totalPaise']);
        $this->assertSame(1500, $snapshot['tdhNetMarginPaise']);
        $this->assertSame(1800, $snapshot['buyerGstPaise']);
        $this->assertSame(11800, $snapshot['buyerPayablePaise']);
        $this->assertCount(2, $snapshot['referrals']['sides']);
    }

    public function test_buyer_gst_does_not_enter_the_creator_earning(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $design = Design::query()->create([
            'user_id' => $seller->id,
            'title' => 'Principal Reseller Design',
            'price_paise' => 10000,
            'size' => '6 x 6',
            'color' => 'Blue',
        ]);
        $order = PaymentOrder::query()->create([
            'buyer_id' => $buyer->id,
            'design_id' => $design->id,
            'razorpay_order_id' => 'order_principal_reseller_earning',
            'amount_paise' => 11800,
            'taxable_amount_paise' => 10000,
            'buyer_gst_basis_points' => 1800,
            'buyer_gst_paise' => 1800,
            'currency' => 'INR',
            'payment_environment' => 'test',
            'pricing_model_version' => PrincipalResellerPricingService::VERSION,
            'pricing_snapshot' => [
                'pricingModelVersion' => PrincipalResellerPricingService::VERSION,
                'creatorSharePaise' => 8000,
                'tdhMarginPaise' => 2000,
                'referrals' => ['sides' => []],
            ],
            'commission_basis_points' => 2000,
            'status' => 'paid',
        ]);
        $purchase = Purchase::query()->create([
            'buyer_id' => $buyer->id,
            'design_id' => $design->id,
            'payment_order_id' => $order->id,
            'razorpay_payment_id' => 'pay_principal_reseller_earning',
            'amount_paise' => 11800,
            'currency' => 'INR',
            'payment_environment' => 'test',
            'status' => 'paid',
            'purchased_at' => now(),
        ]);

        $earning = app(SaleEarningService::class)->createForDesignPurchase($purchase, $design);

        $this->assertSame(1800, $earning->buyer_gst_paise);
        $this->assertSame(2000, $earning->commission_paise);
        $this->assertSame(8000, $earning->seller_net_paise);
        $this->assertSame(8000, $earning->calculation_snapshot['principal_reseller']['creatorSharePaise']);
    }
}
