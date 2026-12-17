<?php

namespace Tests\Feature;

use App\Models\Design;
use App\Models\PaymentOrder;
use App\Models\Purchase;
use App\Models\SellerLedgerEntry;
use App\Models\SellerProfile;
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

    public function test_verified_gst_creator_receives_creator_gst_separately_from_base_earning(): void
    {
        SiteSetting::current()->update([
            'tdh_margin_basis_points' => 2000,
            'creator_gst_enabled' => true,
            'creator_gst_basis_points' => 1800,
            'tdh_tax_state_code' => '24',
        ]);
        SiteSetting::forgetCache();

        $seller = User::factory()->create();
        $profile = SellerProfile::query()->create([
            'user_id' => $seller->id,
            'tax_state_code' => '24',
            'gst_registered' => true,
            'gstin' => '24AAAAA0000A1Z5',
            'gstin_verification_status' => 'verified',
            'kyc_status' => 'verified',
            'kyc_verified_at' => now(),
        ]);
        $profile->invoiceAuthorizations()->create([
            'status' => 'approved',
            'agreement_version' => 'creator-invoice-authorization-v1',
            'agreement_text_snapshot' => 'Approved creator invoice authorization.',
            'agreement_sha256' => hash('sha256', 'Approved creator invoice authorization.'),
            'accepted_at' => now(),
            'approved_at' => now(),
        ]);
        $buyer = User::factory()->create();
        $design = Design::query()->create([
            'user_id' => $seller->id,
            'title' => 'GST Creator Design',
            'price_paise' => 10000,
            'size' => '6 x 6',
            'color' => 'Green',
        ]);
        $creatorTax = app(PrincipalResellerPricingService::class)->creatorTax(8000, $seller);
        $order = PaymentOrder::query()->create([
            'buyer_id' => $buyer->id,
            'design_id' => $design->id,
            'razorpay_order_id' => 'order_creator_gst_earning',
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
                'creatorTax' => $creatorTax,
                'referrals' => ['sides' => []],
            ],
            'commission_basis_points' => 2000,
            'status' => 'paid',
        ]);
        $purchase = Purchase::query()->create([
            'buyer_id' => $buyer->id,
            'design_id' => $design->id,
            'payment_order_id' => $order->id,
            'razorpay_payment_id' => 'pay_creator_gst_earning',
            'amount_paise' => 11800,
            'currency' => 'INR',
            'payment_environment' => 'test',
            'status' => 'paid',
            'purchased_at' => now(),
        ]);

        $earning = app(SaleEarningService::class)->createForDesignPurchase($purchase, $design);

        $this->assertSame(8000, $earning->creator_supply_paise);
        $this->assertSame(1440, $earning->creator_gst_paise);
        $this->assertSame(9440, $earning->creator_invoice_total_paise);
        $this->assertSame(720, $earning->creator_cgst_paise);
        $this->assertSame(720, $earning->creator_sgst_paise);
        $this->assertSame(0, $earning->creator_igst_paise);
        $this->assertSame(9440, $earning->seller_net_paise);
        $this->assertSame(1800, $earning->buyer_gst_paise);
        $this->assertDatabaseHas('seller_ledger_entries', [
            'sale_earning_id' => $earning->id,
            'entry_type' => 'sale_earning_pending',
            'balance_bucket' => 'pending',
            'amount_paise' => 8000,
        ]);
        $this->assertDatabaseHas('seller_ledger_entries', [
            'sale_earning_id' => $earning->id,
            'entry_type' => 'creator_gst_pending',
            'balance_bucket' => 'pending',
            'amount_paise' => 1440,
        ]);
        $this->assertSame(9440, SellerLedgerEntry::query()->sum('amount_paise'));
    }
}
